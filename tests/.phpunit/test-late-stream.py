#!/usr/bin/env python3
"""Prove that closing stderr cannot hide a caught post-framework diagnostic."""
import sys
sys.dont_write_bytecode = True
import argparse
import base64
import json
import os
from pathlib import Path
import re
import subprocess
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[2]


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--php', action='append', choices=('74', '85'))
    options = parser.parse_args()
    rows = []
    for version in options.php or ('74', '85'):
        for method, expected in [('testHealthyClosedStderr', 0), ('testCaughtLateClosedStderr', 70)]:
            environment = dict(os.environ, PHP_BINARY='/Users/tomjaeger/Library/Application Support/Herd/bin/php' + version)
            command = [str(ROOT / 'tests/.phpunit/run-phpunit.sh'), '-c', str(ROOT / 'phpunit.xml'),
                       '--do-not-cache-result', str(ROOT / 'tests/Fixtures/Diagnostics/LateClosedStderrTest.php'),
                       '--filter', method + '$']
            completed = subprocess.run(command, cwd=ROOT, env=environment, capture_output=True, timeout=60)
            reports = re.findall(rb'(?m)^LOW_LIST_RUN=([^\r\n]+)$', completed.stdout)
            assert len(reports) == 1
            directory = Path(reports[0].decode())
            receipt = json.loads((directory / 'receipt.json').read_text())
            cases = list(ET.parse(directory / 'junit.xml').iter('testcase'))
            assert len(cases) == 1 and int(cases[0].get('assertions')) == 1 and not list(cases[0])
            assert completed.returncode == expected
            assert bool(receipt['valid']) is (expected == 0)
            engine = (directory / 'engine-main.log').read_bytes()
            if expected != 0:
                match = re.search(rb'LOW_LIST_DIAGNOSTIC (\{[^\r\n]+\})', engine)
                assert match is not None
                event = json.loads(match[1])
                assert event['severity'] == 16384
                assert base64.b64decode(event['message_base64']) == b'LOW_LIST_LATE_CLOSED_STDERR'
            if expected == 0:
                assert receipt['status'] == 0 and not engine
            rows.append({'php': version, 'method': method, 'checked_exit': completed.returncode,
                         'inner_status': receipt['status'], 'valid': receipt['valid'],
                         'tests': 1, 'assertions': 1, 'engine_bytes': len(engine), 'directory': str(directory)})
    print(json.dumps(rows, indent=2))


if __name__ == '__main__':
    main()
