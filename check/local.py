# local.py folder version: the package in this folder is offered to the project as this version
import json, sys
folder, version = sys.argv[1:3]
c = json.load(open('composer.json')); p = json.load(open(folder + '/composer.json'))
p = {k: v for k, v in p.items() if k in ('name', 'type', 'license', 'replace', 'autoload', 'require', 'extra', 'conflict')}
p.update({'version': version, 'dist': {'type': 'path', 'url': folder}, 'transport-options': {'symlink': False}})
r = c.get('repositories') or []; r = list(r.values()) if isinstance(r, dict) else r
c['repositories'] = [{'type': 'package', 'package': p}] + r
json.dump(c, open('composer.json', 'w'), indent=4)
