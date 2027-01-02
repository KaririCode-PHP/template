"""Divide the mutation campaign over several machines and judge it as a whole (ADR-015).

    plan PLAN            divide the source files by the seconds their mutants took
    run PLAN INDEX OUT   run one part with the OPcache of mutation.py
    verdict PLAN PARTS   require every part and apply the thresholds of infection.json5 to the sum

`kcode evidence mutation-orchestrator` lists the files, runs Infection with the configuration of the
project and proves that the parts are one complete campaign of the same revision and toolchain.
"""
import collections
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile

sys.dont_write_bytecode = True

from mutation import check_environment, mutation_environment

ROOT = Path(__file__).resolve().parents[2]
SECONDS = Path(__file__).with_name("mutation-seconds.json")
SHARDS = 8
ORCHESTRATOR = ["kcode", "--no-docker", "evidence", "mutation-orchestrator"]
# Two, and not every CPU, because aggregate-shards accepts no other number.
THREADS = 2


def require(condition, message):
    if not condition:
        raise SystemExit(f"Mutation campaign refused: {message}")


def read(path):
    return json.loads(Path(path).read_text(encoding="utf-8"))


def weights(sizes, seconds):
    """Milliseconds for each file: as estimated from the last renewal, or by size for a file that is new."""
    rates = sorted(seconds[path] / size for path, size in sizes.items() if path in seconds)
    rate = rates[len(rates) // 2] if rates else 1
    return {path: 1 + round(1000 * seconds.get(path, size * rate)) for path, size in sizes.items()}


def measured(parts):
    """Estimated seconds of each file: the seconds of its part, shared out by its mutants.

    A mutant that timed out counts as twenty, as in the history model of the orchestrator.
    """
    seconds = {}
    for duration, paths, report in parts:
        seconds.update(dict.fromkeys(paths, 0.0))
        shares = collections.Counter()
        for outcome, rows in report.items():
            for row in rows if isinstance(rows, list) else []:
                path = Path(row["mutator"]["originalFilePath"]).as_posix()
                shares[path[path.rindex("/src/") + 1:]] += 20 if outcome == "timeouted" else 1
        seconds.update({path: round(duration * share / sum(shares.values()), 1) for path, share in shares.items()})
    return dict(sorted(seconds.items()))


def thresholds(text):
    found = {key: float(value) for key, value in re.findall(r'"(minMsi|minCoveredMsi)"\s*:\s*([0-9.]+)', text)}
    require(set(found) == {"minMsi", "minCoveredMsi"}, "infection.json5 must set both thresholds")
    return found


def score(counts):
    """The metrics of Infection, where a mutant that timed out counts as detected."""
    total = counts["totalMutantsCount"] - counts["skippedCount"] - counts["ignoredCount"]
    missed = counts["escapedCount"] + counts["notCoveredCount"]
    covered = total - counts["notCoveredCount"]
    return {
        "minMsi": 100 * (total - missed) / total if total else 0.0,
        "minCoveredMsi": 100 * (total - missed) / covered if covered else 0.0,
    }


def reaches(counts, floor):
    return all(value >= floor[key] for key, value in score(counts).items())


def refusal(parts, counts, floor):
    """Why the campaign is refused, or None. Each part has its exit status and its counts."""
    for index, (status, part) in enumerate(parts):
        # Infection applies the thresholds to its own part. Only that explains a status other than 0.
        if status != 0 and not (status == 1 and not reaches(part, floor)):
            return f"part {index} ended with exit status {status}"
    if counts["skippedCount"] != 0:
        return f"{counts['skippedCount']} mutants were skipped for time, so no test judged them"
    if not reaches(counts, floor):
        return f"the score is under the thresholds: {score(counts)}"
    return None


def plan(output):
    names = subprocess.check_output(
        ["php", ".kcode/vendor/bin/infection", "config:list-sources", "--no-ansi"], cwd=ROOT, text=True).split()
    sizes = {name: (ROOT / name).stat().st_size for name in names}
    with tempfile.TemporaryDirectory() as directory:
        history = Path(directory) / "weights.json"
        history.write_text(json.dumps(weights(sizes, read(SECONDS))), encoding="utf-8")
        return subprocess.run([*ORCHESTRATOR, "plan", output, "--shards", str(SHARDS), "--weights", str(history)], cwd=ROOT).returncode


def run(plan_path, index, output):
    with mutation_environment(ROOT) as env:
        check_environment(ROOT, env)
        # A plan names its run and attempt. A part that runs again keeps the plan of the earlier attempt.
        env["GITHUB_RUN_ID"], env["GITHUB_RUN_ATTEMPT"] = read(plan_path)["identity"]["run"].split(":")
        return subprocess.run(
            [*ORCHESTRATOR, "run", plan_path, output, "--mode", "shard", "--index", index,
             "--threads", str(THREADS)], cwd=ROOT, env=env).returncode


def verdict(plan_path, root):
    root = Path(root)
    subprocess.run([*ORCHESTRATOR, "aggregate-shards", plan_path, str(root), str(root / "comparison.json")],
                   check=True, stdout=subprocess.DEVNULL)
    result = read(root / "comparison.json")
    reports = [read(root / f"shard-{part['index']}" / "mutations.json") for part in result["shards"]]
    groups = read(plan_path)["groups"]
    seconds = measured((part["seconds"], groups[part["index"]]["paths"], report) for part, report in zip(result["shards"], reports))
    (root / SECONDS.name).write_text(json.dumps(seconds, indent=2) + "\n", encoding="utf-8")
    parts = [(part["exit_code"], report["stats"]) for part, report in zip(result["shards"], reports)]
    print(json.dumps({"counts": result["counts"], "score": score(result["counts"]), "parts": result["shards"]}, indent=2))
    reason = refusal(parts, result["counts"], thresholds((ROOT / "infection.json5").read_text(encoding="utf-8")))
    require(reason is None, reason)
    return 0


def main(arguments):
    operations = {"plan": (plan, 1), "run": (run, 3), "verdict": (verdict, 2)}
    require(len(arguments) > 0 and arguments[0] in operations, "say plan, run or verdict")
    operation, count = operations[arguments[0]]
    require(len(arguments) == count + 1, f"{arguments[0]} takes {count} arguments")
    return operation(*arguments[1:])


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
