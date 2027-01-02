"""The rules that divide and judge the mutation campaign (ADR-015)."""
import importlib.util
from pathlib import Path
import sys
import unittest

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).parent))
SPEC = importlib.util.spec_from_file_location("shards", Path(__file__).with_name("mutation-shards.py"))
shards = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(shards)

FLOOR = {"minMsi": 80.0, "minCoveredMsi": 80.0}


def counts(total, escaped=0, uncovered=0, skipped=0, ignored=0):
    return {"totalMutantsCount": total, "escapedCount": escaped, "notCoveredCount": uncovered,
            "skippedCount": skipped, "ignoredCount": ignored}


class MutationShardsTest(unittest.TestCase):
    def test_a_file_without_a_measure_weighs_by_its_size(self):
        self.assertEqual({"a": 2001, "b": 4001, "new": 1001},
                         shards.weights({"a": 100, "b": 200, "new": 50}, {"a": 2.0, "b": 4.0, "gone": 9.0}))
        self.assertEqual({"a": 100001}, shards.weights({"a": 100}, {}))

    def test_the_files_of_a_part_share_its_seconds_by_their_mutants(self):
        def rows(*names):
            return [{"mutator": {"originalFilePath": f"/src/work/src/{name}"}} for name in names]
        first = {"stats": {"escapedCount": 1}, "escaped": rows("B.php"), "killed": rows("A.php", "B.php", "B.php")}
        second = {"stats": {}, "timeouted": rows("C.php"), "killed": rows(*["D.php"] * 20)}
        self.assertEqual({"src/A.php": 2.5, "src/B.php": 7.5, "src/C.php": 30.0, "src/D.php": 30.0, "src/Empty.php": 0.0},
                         shards.measured([(10.0, ["src/A.php", "src/B.php", "src/Empty.php"], first), (60.0, ["src/C.php", "src/D.php"], second)]))

    def test_the_score_leaves_out_what_no_test_judged(self):
        self.assertEqual({"minMsi": 80.0, "minCoveredMsi": 100 * 80 / 90}, shards.score(counts(102, 10, 10, 1, 1)))
        self.assertEqual({"minMsi": 0.0, "minCoveredMsi": 0.0}, shards.score(counts(0)))

    def test_a_complete_campaign_over_the_thresholds_passes(self):
        weak, strong = counts(10, escaped=5), counts(90, escaped=10)
        self.assertIsNone(shards.refusal([(1, weak), (0, strong)], counts(100, escaped=15), FLOOR))
        self.assertIsNone(shards.refusal([(0, strong)], counts(100, escaped=20), FLOOR))

    def test_what_refuses_a_campaign(self):
        good = counts(100, escaped=10)
        for reason, parts, total in (
            ("exit status 1", [(0, good), (1, good)], good),
            ("exit status 2", [(2, counts(10, escaped=5))], good),
            ("skipped", [(0, good)], counts(100, escaped=10, skipped=1)),
            ("under the thresholds", [(0, good)], counts(100, escaped=21)),
            ("under the thresholds", [(0, good)], counts(100, escaped=1, uncovered=20)),
        ):
            with self.subTest(reason):
                self.assertIn(reason, shards.refusal(parts, total, FLOOR) or "")

    def test_the_thresholds_are_those_of_the_project(self):
        text = (shards.ROOT / "infection.json5").read_text(encoding="utf-8")
        self.assertEqual(FLOOR, shards.thresholds(text))
        with self.assertRaises(SystemExit):
            shards.thresholds('"minMsi": 80')


if __name__ == "__main__":
    unittest.main()
