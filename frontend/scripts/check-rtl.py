"""Verify the entry document and the bundled Quasar direction rules after build."""
import re
from html.parser import HTMLParser
from pathlib import Path


class Entry(HTMLParser):
    def __init__(self):
        super().__init__()
        self.root = {}
        self.styles = []

    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        if tag == 'html':
            self.root = values
        if tag == 'link' and values.get('rel') == 'stylesheet':
            self.styles.append(values['href'])


for app in ('admin', 'manager', 'teacher', 'student', 'parent', 'public'):
    mode = 'pwa' if app in ('manager', 'teacher', 'student') else 'spa'
    folder = Path('apps') / app / 'dist' / mode
    entry = Entry()
    entry.feed((folder / 'index.html').read_text())
    css = ''.join((folder / url.lstrip('/')).read_text() for url in entry.styles)
    rules = re.search(r'\[dir=["\']?rtl["\']?\] #q-app\s*\{[^}]*direction:\s*rtl', css)
    if entry.root.get('dir') != 'rtl' or entry.root.get('lang') != 'fa' or not rules:
        raise SystemExit(f'{app}: missing Persian RTL entry or Quasar RTL styles')
    print(f'{app}: RTL verified')
