# dry runs only: what each update command takes on the lock files of published projects
import json, os, subprocess, urllib.request
C, M = 'se7enxweb/exponential-platform-dxp-core', 'se7enxweb/exponential-platform-dxp'
lists = [('exponential-platform-nexus', t) for t in ('1.3.0.6', '1.3.0.16', '1.3.0.20', 'v1.2.0.13', 'v1.2.0.17', 'v1.1.0.18', 'v1.1.0.22')] \
      + [('exponential-platform-legacy', t) for t in ('v5.0.3.12', 'v5.0.3.16', 'v4.6.23.14', 'v4.6.23.17')] \
      + [('exponential-platform-nexus-starter', '1.0.0.8'), ('exponential-platform-dxp-starter', '1.0.0.5'), ('exponential-platform-legacy-starter', '1.0.0.6')]
cmds = {'metapackage -W': [M, '--with-all-dependencies'], 'core': [C], 'core -W': [C, '--with-all-dependencies'], 'complete': []}
def get(r, t, f):
    try: return urllib.request.urlopen(f'https://raw.githubusercontent.com/se7enxweb/{r}/{t}/{f}').read()
    except Exception as e: print('  ', f, e)
pk = lambda l: {p['name']: p['version'] for p in l['packages'] + l['packages-dev']}
print(subprocess.run(['composer', '--version'], capture_output=True, text=True).stdout.splitlines()[0], sorted(k for k in os.environ if k.startswith('COMPOSER_')))
for r, t in lists:
    print(f'\n## {r} {t}', flush=True); a, b = get(r, t, 'composer.json'), get(r, t, 'composer.lock')
    if not a or not b: continue
    old = pk(json.loads(b)); print(f'   lock: core {old.get(C)}, metapackage {old.get(M)}, dev versions {sum("dev" in v for v in old.values())}, minimum-stability {json.loads(a).get("minimum-stability")}, prefer-stable {json.loads(a).get("prefer-stable")}')
    for k, c in cmds.items():
        os.makedirs('/tmp/r', exist_ok=True); open('/tmp/r/composer.json', 'wb').write(a); open('/tmp/r/composer.lock', 'wb').write(b)
        x = subprocess.run(['composer', 'update', *c, '--no-install', '--no-scripts', '--no-plugins', '--no-ansi', '--ignore-platform-req=ext-*'], cwd='/tmp/r', capture_output=True, text=True)
        if x.returncode:
            print(f'   {k}: exit {x.returncode}: ' + ' / '.join(l.strip() for l in x.stderr.splitlines() if 'Problem' in l or l.strip().startswith('- '))[:900], flush=True); continue
        new = pk(json.load(open('/tmp/r/composer.lock'))); ch = [n for n in set(old) | set(new) if old.get(n) != new.get(n)]
        dev = [f'{n} {old.get(n)} => {new[n]}' for n in sorted(ch) if 'dev' in new.get(n, '') and 'dev' not in (old.get(n) or '')]
        print(f'   {k}: core {new.get(C)}, metapackage {new.get(M)}, changed {len(ch)}, stable to dev {dev[:6]}', flush=True)
