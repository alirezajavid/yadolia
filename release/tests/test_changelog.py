import importlib.util
import subprocess
import tempfile
import unittest
from argparse import Namespace
from pathlib import Path

spec = importlib.util.spec_from_file_location("changelog", Path(__file__).parents[1] / "generate-changelog.py")
changelog = importlib.util.module_from_spec(spec)
spec.loader.exec_module(changelog)


class ChangelogTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.repos = [Path(self.temp.name) / n for n in ("backend", "frontend")]
        for repo in self.repos:
            subprocess.run(["git", "init", "-q", "-b", "main", str(repo)], check=True)
            self.commit(repo, "chore: initial")
        self.base = [changelog.resolve(repo, "HEAD") for repo in self.repos]

    def commit(self, repo, message):
        subprocess.run(["git", "-C", str(repo), "-c", "user.name=Test", "-c", "user.email=test@example.invalid",
                        "commit", "-q", "--allow-empty", "-m", message], check=True)

    def args(self, version="0.1.1"):
        return Namespace(version=version, build_id="test-build", backend_repo=self.repos[0], frontend_repo=self.repos[1],
                         backend_from=self.base[0], frontend_from=self.base[1], backend_to="HEAD", frontend_to="HEAD")

    def test_role_filter_and_dedupe(self):
        msg = "fix: internal details\n\nChangelog-fa: اصلاح گزارش کلاس\nChangelog-audience: teacher,manager"
        self.commit(self.repos[0], msg)
        self.commit(self.repos[1], msg)
        self.commit(self.repos[0], "feat: unrelated\n\nChangelog-audience: internal")
        data = changelog.generate(self.args())
        self.assertEqual(len(data["releaseNotes"]), 1)
        self.assertEqual(len(data["apps"]["teacher"]), 1)
        self.assertEqual(data["apps"]["student"], [])
        self.assertNotIn("internal details", changelog.markdown(data))

    def test_unreviewed_feature_rejected(self):
        self.commit(self.repos[0], "feat: private raw detail")
        with self.assertRaisesRegex(ValueError, "missing reviewed"):
            changelog.generate(self.args())

    def test_unsafe_public_text_rejected(self):
        self.commit(self.repos[0], "fix: details\n\nChangelog-fa: اصلاح https://private.example\nChangelog-audience: all")
        with self.assertRaisesRegex(ValueError, "unsafe"):
            changelog.generate(self.args())

    def test_invalid_audience_and_version(self):
        with self.assertRaisesRegex(ValueError, "SemVer"):
            changelog.generate(self.args("01.0.0"))
        with self.assertRaisesRegex(ValueError, "SemVer"):
            changelog.generate(self.args("1.0.0-01"))
        self.commit(self.repos[0], "fix: details\n\nChangelog-fa: اصلاح خطا\nChangelog-audience: unknown")
        with self.assertRaisesRegex(ValueError, "audience"):
            changelog.generate(self.args())

    def test_breaking_cannot_be_internal(self):
        self.commit(self.repos[0], "feat(api)!: change\n\nChangelog-audience: internal")
        with self.assertRaisesRegex(ValueError, "internal"):
            changelog.generate(self.args())

    def test_empty_range(self):
        self.assertEqual(changelog.generate(self.args())["releaseNotes"], [])


if __name__ == "__main__":
    unittest.main()
