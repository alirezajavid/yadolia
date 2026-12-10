import importlib.util
import json
import tempfile
import unittest
from pathlib import Path

BASE=Path(__file__).parents[1]
def load(name):
    spec=importlib.util.spec_from_file_location(name,BASE/(name+".py"))
    mod=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)
    return mod
runtime=load("prepare-runtime")
nginx=load("nginx-config")
ci=load("check-ci")
env=load("init-env")

class HostTests(unittest.TestCase):
    def test_domain_and_assets(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d)
            candidate=root/"candidate"
            urls={r:"https://"+("site.test" if r=="public" else r+".site.test") for r in [*runtime.ROLES,"api"]}
            for role,mode in runtime.ROLES.items():
                dist=candidate/"frontend/apps"/role/"dist"/mode
                (dist/"assets").mkdir(parents=True)
                (dist/"index.html").write_text("<html>")
                (dist/"release.json").write_text("{}")
                (dist/"assets/entry-123.js").write_text("first")
                if mode=="pwa":
                    (dist/"workbox-abcdef.js").write_text("workbox")
            runtime.prepare(candidate,root,urls)
            cfg=json.loads((candidate/"frontend/apps/teacher/dist/pwa/runtime-config.json").read_text())
            self.assertEqual(cfg,{"schemaVersion":1,"role":"teacher","appOrigin":"https://teacher.site.test","apiBaseUrl":"https://api.site.test/api/v1"})
            self.assertEqual((root/"shared/assets/teacher/entry-123.js").read_text(),"first")
            self.assertEqual((root/"shared/workbox/teacher/workbox-abcdef.js").read_text(),"workbox")
            runtime.prepare(candidate,root,urls)
            (candidate/"frontend/apps/teacher/dist/pwa/assets/entry-123.js").write_text("changed")
            with self.assertRaises(ValueError):
                runtime.prepare(candidate,root,urls)
            with self.assertRaises(ValueError):
                runtime.prepare(candidate,root,{**urls,"admin":urls["teacher"]})

    def test_ci_requires_both_exact_commit_and_latest(self):
        sha="a"*40
        runs=[{"head_sha":sha,"event":"push","name":name,"id":n,"status":"completed","conclusion":"success"} for n,name in enumerate(ci.REQUIRED)]
        self.assertTrue(ci.verify(runs,sha))
        self.assertFalse(ci.verify(runs[:1],sha))
        self.assertFalse(ci.verify(runs,"b"*40))
        self.assertFalse(ci.verify(runs+[{**runs[0],"id":999,"status":"in_progress","conclusion":None}],sha))

    def test_nginx_roles_and_release_pointer(self):
        config=nginx.render("site.test","/opt/yadolia","/run/php/php8.4-fpm.sock","/etc/cert.pem","/etc/key.pem")
        self.assertEqual(config.count("listen 443 ssl;"),7)
        self.assertIn("alias /opt/yadolia/published/frontend/apps/student/dist/pwa/release.json;",config)
        self.assertIn("fastcgi_param SCRIPT_FILENAME $realpath_root/index.php;",config)
        self.assertIn("alias /opt/yadolia/shared/workbox/student/$1;",config)
        with self.assertRaises(ValueError):
            nginx.render("site.test;","/opt/yadolia","/run/php.sock","/etc/cert.pem","/etc/key.pem")

    def test_initial_env_never_overwrites(self):
        with tempfile.TemporaryDirectory() as d:
            shared=Path(d)
            env.initialize(shared,"site.test","yadolia","yadolia","A"*32)
            old=(shared/"backend.env").read_bytes()
            self.assertIn(b"YADOLIA_PUBLIC_ORIGIN=https://site.test",old)
            self.assertEqual((shared/"backend.env").stat().st_mode & 0o777,0o640)
            self.assertEqual((shared/"mysql-backup.cnf").stat().st_mode & 0o777,0o600)
            with self.assertRaises(FileExistsError):
                env.initialize(shared,"site.test","yadolia","yadolia","B"*32)
            self.assertEqual((shared/"backend.env").read_bytes(),old)

if __name__=="__main__":
    unittest.main()
