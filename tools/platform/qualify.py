"""Native diagnostic qualification. No remote dispatch or automatic gate closure."""
import hashlib
import json
import os
from pathlib import Path
import platform
import shutil
import subprocess
import sys
import time

root = Path(__file__).resolve().parents[2]
os.chdir(root)
evidence = root / 'platform-evidence'
evidence.mkdir(exist_ok=False)
results = []
if os.environ.get('QUALIFICATION_RESOLUTION') not in ('lowest', 'latest'):
    raise ValueError('QUALIFICATION_RESOLUTION must be lowest or latest')


def run(name, args):
    started = time.time()
    try:
        process = subprocess.run(args, stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                                 timeout=1800, check=False)
        output, code = process.stdout, process.returncode
    except (OSError, subprocess.TimeoutExpired) as error:
        output, code = str(error).encode(), 125
    (evidence / (name + '.log')).write_bytes(output)
    results.append(dict(name=name, argv=args, exit=code, seconds=time.time() - started))
    (evidence / 'commands.json').write_text(json.dumps(results, indent=2))
    print(name, code, flush=True)
    if code or name == 'directory-diagnostic':
        # Bounded log summary; full fixture-only output remains in the artifact.
        decoded = output.decode('utf-8', errors='replace')
        if name == 'directory-diagnostic':
            print('\n'.join(line for line in decoded.splitlines()
                            if line.startswith('{') or line.startswith('PASS')), flush=True)
        else:
            print(decoded[-6000:], flush=True)
    return code


metadata = dict(platform=platform.platform(), architecture=platform.machine(),
                python=sys.version, cwd=str(root),
                github={key: os.environ.get(key) for key in (
                    'GITHUB_SHA', 'GITHUB_RUN_ID', 'GITHUB_RUN_ATTEMPT', 'GITHUB_JOB',
                    'GITHUB_REPOSITORY', 'GITHUB_SERVER_URL', 'RUNNER_OS', 'RUNNER_ARCH',
                    'ImageOS', 'ImageVersion')})
(evidence / 'environment.json').write_text(json.dumps(metadata, indent=2))
run('revision', ['git', 'rev-parse', 'HEAD'])
run('dirty-state', ['git', 'status', '--porcelain'])
run('php', ['php', '-v'])
run('extensions', ['php', '-m'])
# Resolve Composer's PHP entrypoint so Windows .bat handling needs no shell.
composer = shutil.which('composer')
if composer and composer.lower().endswith(('.bat', '.cmd')):
    candidates = [Path(composer).with_name('composer.phar')]
    composer = next((str(path) for path in candidates if path.is_file()), None)
if not composer:
    raise RuntimeError('Cannot locate Composer entrypoint; no platform bypass allowed')
composer_cmd = ['php', composer] if composer.endswith('.phar') else [composer]
run('composer', composer_cmd + ['--version'])
if platform.system() == 'Windows':
    run('filesystem', ['powershell', '-NoProfile', '-Command',
                      'Get-Volume | Format-List DriveLetter,FileSystem,FileSystemLabel,HealthStatus; '
                      'Get-CimInstance Win32_OperatingSystem | Select-Object Caption,Version,OSArchitecture'])
    run('acl', ['icacls', str(root)])
elif platform.system() == 'Darwin':
    # df resolves the actual mounted device, including APFS repository subdirectories.
    run('mount', ['df', '-P', str(root)])
    volume = subprocess.check_output(['df', '-P', str(root)], text=True).splitlines()[-1].split()[0]
    run('filesystem', ['diskutil', 'info', '-plist', volume])
else:
    run('filesystem', ['findmnt', '-T', str(root)])
    run('identity', ['id'])
# Each job starts with its own checkout, lock, vendor, Composer home and cache.
if (root / 'composer.lock').exists() or (root / 'vendor').exists():
    raise RuntimeError('Qualification requires a clean independent dependency tree')
args = composer_cmd + ['update', '--no-interaction', '--prefer-dist', '--no-progress',
                       '--no-plugins', '--no-scripts']
if os.environ.get('QUALIFICATION_RESOLUTION') == 'lowest':
    args.append('--prefer-lowest')
acquisition = run('acquisition', args)
if (root / 'composer.lock').exists():
    shutil.copyfile(root / 'composer.lock', evidence / 'composer.lock')
if acquisition == 0:
    run('audit', composer_cmd + ['audit', '--locked', '--format=json'])
    run('install', composer_cmd + ['install', '--no-interaction', '--no-progress'])
    run('platform', composer_cmd + ['check-platform-reqs'])
    run('dependencies', composer_cmd + ['show', '--locked', '--format=json'])
    run('directory-diagnostic', ['php', 'tools/platform/directory-diagnostic.php', 'vendor/autoload.php'])
    run('qa', composer_cmd + ['qa'])
    run('filesystem-tests', ['php', 'vendor/bin/phpunit', '--filter', 'FilesystemGenerator',
                             '--log-junit', str(evidence / 'filesystem.junit.xml'), '--display-skipped',
                             '--display-warnings', '--display-phpunit-deprecations', '--fail-on-warning'])
    run('registry', ['php', 'tools/registry-snapshot.php', '--check'])
    run('catalog', ['php', 'tools/standard-catalog.php', '--check', '--core-only'])
    run('native-controls', ['php', 'tools/platform/controls.php', 'vendor/autoload.php'])
(evidence / 'sha256.json').write_text(json.dumps({
    str(path.relative_to(evidence)): hashlib.sha256(path.read_bytes()).hexdigest()
    for path in evidence.rglob('*') if path.is_file()}, indent=2))
# Even exit 0 requires review of skips, ACLs and all outstanding report controls.
sys.exit(1 if any(item['exit'] for item in results) else 0)
