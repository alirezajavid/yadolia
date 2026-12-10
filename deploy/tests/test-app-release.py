import importlib.util
import json
import tempfile
import unittest
from pathlib import Path

spec = importlib.util.spec_from_file_location('release', Path(__file__).parents[1] / 'write-app-release.py')
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

class AppReleaseTest(unittest.TestCase):
    def test_scoped_notes(self):
        with tempfile.TemporaryDirectory() as d:
            src, dst = Path(d) / 'all.json', Path(d) / 'app.json'
            src.write_text(json.dumps({'schemaVersion':1,'productVersion':'0.10.0','buildId':'abc','apps':{
                'teacher':[{'audience':['teacher'],'title':'تغییر','description':'گزارش'}],
                'admin':[{'audience':['admin'],'title':'private admin','description':''}]
            }}))
            module.write(src,'teacher',dst)
            result=json.loads(dst.read_text())
            self.assertEqual(result['version'],'0.10.0')
            self.assertEqual(result['notes'],[{'title':'تغییر','description':'گزارش'}])
            self.assertNotIn('private admin', dst.read_text())
            with self.assertRaises(ValueError):
                module.write(src,'wrong',dst)

if __name__ == '__main__':
    unittest.main()
