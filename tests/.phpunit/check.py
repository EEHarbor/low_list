#!/usr/bin/env python3
"""Check fresh complete PHP evidence, including retained caught diagnostics."""
import sys
sys.dont_write_bytecode=True
import base64,hashlib,json,os,re,signal,stat,subprocess,tempfile,time,xml.etree.ElementTree as ET
from pathlib import Path
ROOT=Path(__file__).resolve().parents[2]
VERSIONS={'74':'7.4.33','80':'8.0.30','81':'8.1.33','82':'8.2.30','83':'8.3.28','84':'8.4.15','85':'8.5.0'}


def fingerprint():
    return {str(p.relative_to(ROOT)):hashlib.sha256(p.read_bytes()).hexdigest() for p in sorted((ROOT/'low_list').rglob('*')) if p.is_file()}


def inputs():
    files = [ROOT/'phpunit.xml']
    for folder in [ROOT/'tests']:
        files += [p for p in folder.rglob('*') if p.is_file()
                  and '.reports' not in p.parts and p.suffix not in ['.phar', '.pyc']]
    return {str(p.relative_to(ROOT)):hashlib.sha256(p.read_bytes()).hexdigest() for p in sorted(files)}


def support_line(file, needle):
    source = file.read_text()
    assert source.count(needle) == 1
    return source[:source.index(needle)].count('\n') + 1


def control_outcome(control, record, events, stdout, extra, cases):
    """Verify finite authored support faults without accepting add-on diagnostics."""
    assert control['files'] == record['control_files_after']
    assert all(re.fullmatch('[0-9a-f]{64}', value) for value in control['files'].values())
    identity = (control['class'], control['method'])
    assert any(case.get('class') == identity[0] and case.get('name').split(' with data set ')[0] == identity[1]
               and case.get('file') == str(ROOT/'tests/tests/Unit'/(identity[0].split('\\')[-1]+'.php')) for case in cases)
    arguments = record['arguments']
    native = ROOT/'tests/Support/native-probe.php'
    environment = ROOT/'tests/Support/Environment.php'
    collaborator = ROOT/'tests/Support/Collaborators.php'
    files = control['files']
    if identity == ('LowListTests\\StartupDiagnosticTest', 'testEarlyEntryHandler'):
        private = [Path(file) for file in files if file not in [str(environment), str(collaborator)]]
        assert len(private) == 2 and len(arguments) == 1
        dependency = next(file for file in private if file.name == 'dependency.php')
        entry = next(file for file in private if file.name in ['guarded.php', 'unguarded.php'])
        assert entry.parent == dependency.parent and re.fullmatch('startup-[0-9a-f]{16}', entry.parent.name)
        assert any(part.startswith('low-list-tests-') for part in entry.parts)
        assert arguments == [str(entry.parent/'continued')] and entry.as_posix() in record['command']
        assert not record['expired'] and not events and stdout == b''
        if entry.name == 'guarded.php':
            assert record['status'] == 255 and extra.startswith(b'Fatal error: Uncaught ErrorException:')
            assert str(dependency).encode() in extra and (b'fopen(' in extra or b'suppressed startup deprecation' in extra)
        else:
            assert record['status'] == 0 and extra == b''
        return
    assert set(files) == {str(native), str(environment), str(collaborator)}
    for file, digest in files.items():
        assert hashlib.sha256(Path(file).read_bytes()).hexdigest() == digest
    profiles = {
        ('diagnostic', ''): ('NativeSourceTest', 'testDiagnosticHarnessDetectsSuppression'),
        ('validation-abnormal-exit', ''): ('NativeSourceTest', 'testValidationOracleRejectsAbnormalExit'),
        ('stall', ''): ('NativeSourceTest', 'testNativeProbeDeadline'),
        ('contract-negative', 'read-directory'): ('FileHelperContractTest', 'testReadDirectoryReachesNativeDiagnostic'),
        ('contract-negative', 'write-directory'): ('FileHelperContractTest', 'testWriteDirectoryReachesNativeDiagnostic'),
        ('contract-negative', 'null-index'): ('FieldtypeContractTest', 'testNativeNullIndexBoundary'),
    }
    key = (arguments[0], arguments[1] if len(arguments) == 2 else '')
    assert len(arguments) in [1, 2] and key in profiles
    assert identity == ('LowListTests\\'+profiles[key][0], profiles[key][1])
    assert record['command'][-len(arguments):] == arguments
    mode, case = key
    if mode == 'stall':
        assert record['expired'] and record['status'] != 0 and not events
        assert stdout == b'STALL_READY\n' and extra == b'STALL_STDERR\n'
        return
    assert not record['expired']
    if mode == 'validation-abnormal-exit':
        assert record['status'] == 23 and not events and not extra
        assert stdout == b'Invalid internal .phar file (checksum error)'
        return
    if case == 'null-index' and int(Path(record['command'][0]).name[-2:]) < 85:
        assert record['status'] == 0 and not events and not extra
        assert json.loads(stdout) == {'value':False, 'writes':[]}
        return
    assert record['status'] != 0 and len(events) == 1
    event = events[0]
    message = base64.b64decode(event['message_base64']).decode()
    file = Path(base64.b64decode(event['file_base64']).decode())
    if mode == 'diagnostic':
        assert file == native and event['severity'] == 16384 and message == 'suppressed diagnostic probe'
        needle = "@trigger_error('suppressed diagnostic probe', E_USER_DEPRECATED);"
        assert extra.startswith(b'Fatal error: Uncaught ErrorException: suppressed diagnostic probe') and stdout == b''
    else:
        assert extra == b''
        result = json.loads(stdout)
        assert result['class'] == 'ErrorException' and result['message'] == message and result['writes'] == []
        if case == 'read-directory':
            assert file == environment and event['severity'] == 8
            assert re.fullmatch(r'file_get_contents\(\): [Rr]ead of [0-9]+ bytes failed with errno=21 Is a directory', message)
            needle = 'return file_exists($path) ? file_get_contents($path) : false;'
        elif case == 'write-directory':
            assert file == environment and event['severity'] == 2
            assert re.fullmatch(r'fopen\(.*/low-list-tests-[^/]+/low-list-contract-[0-9a-f]{16}/\): [Ff]ailed to open stream: Is a directory', message)
            needle = 'if (!$file = @fopen($path, $mode)) {'
        elif case == 'null-index':
            assert file == collaborator and event['severity'] == 8192
            assert message == 'Using null as an array offset is deprecated, use an empty string instead'
            needle = 'if (!isset($values[$name])) {'
    assert event['line'] == support_line(file, needle)


def engine_identity(path, before, after, raw):
    """Join held/native log bytes to the original private regular file."""
    named = path.lstat()
    assert stat.S_ISREG(named.st_mode) and stat.S_IMODE(named.st_mode) == 0o600
    assert named.st_uid == os.getuid() and named.st_nlink == 1
    assert before['dev'] == after['dev'] == named.st_dev and before['ino'] == after['ino'] == named.st_ino
    assert before['size'] == 0 and after['size'] == named.st_size == len(raw)
    assert path.read_bytes() == raw


def engine_mirror(control, arguments, raw, extra):
    """Allow only an existing verified synthetic fatal's exact native mirror."""
    if not raw:
        return
    assert control is not None and extra.startswith(b'Fatal error: Uncaught ErrorException:')
    identity = (control['class'], control['method'])
    assert (identity == ('LowListTests\\NativeSourceTest', 'testDiagnosticHarnessDetectsSuppression') and arguments == ['diagnostic']) or identity == ('LowListTests\\StartupDiagnosticTest', 'testEarlyEntryHandler')
    # The engine adds a clock prefix/PHP label; every actual frame byte remains.
    prefix = re.match(rb'\A\[[0-9]{2}-[A-Za-z]{3}-[0-9]{4} [0-9]{2}:[0-9]{2}:[0-9]{2} [^\]\r\n]+\] PHP ', raw)
    assert prefix is not None
    mirror = raw[prefix.end():]
    mirror = re.sub(rb'\AFatal error:  ', b'Fatal error: ', mirror, count=1)
    assert mirror == extra


def captures(directory, php, version):
    index = directory/'native-index.json'
    if not index.exists():
        assert not list(directory.glob('native-*.json'))
        return []
    plans = json.loads(index.read_text())
    cases = list(ET.parse(directory/'junit.xml').iter('testcase'))
    records = []
    for number, plan in enumerate(plans, 1):
        assert plan['index'] == number
        path = directory/('native-%04d.json' % number)
        record = json.loads(path.read_text())
        assert record['command'] == plan['command'] and record['pid'] > 0
        control = record['control']
        assert plan['arguments'] == {'probe':record['arguments'], 'control':control}
        command = record['command']
        for setting in ['error_reporting=-1', 'display_errors=stderr', 'display_startup_errors=1']:
            assert any(command[i:i+2] == ['-d', setting] for i in range(len(command)-1))
        streams = {}
        for name in ['stdout_base64', 'stderr_base64', 'engine_log_base64']:
            value = base64.b64decode(record[name], validate=True)
            assert base64.b64encode(value).decode() == record[name]
            streams[name] = value
        boot, events, extra = parse(streams['stderr_base64'], record['pid'])
        engine_path = Path(record['engine_log_path'])
        assert engine_path.parent == directory and re.fullmatch('engine-native-[0-9a-f]{24}\\.log', engine_path.name)
        assert record['engine_log_valid'] is True
        engine_identity(engine_path, record['engine_log_before'], record['engine_log_after'], streams['engine_log_base64'])
        assert any(command[i:i+2] == ['-d', 'log_errors=1'] for i in range(len(command)-1))
        assert any(command[i:i+2] == ['-d', 'error_log='+str(engine_path)] for i in range(len(command)-1))
        assert boot == {'pid':record['pid'], 'binary':php, 'php':version, 'reporting':-1,
                        'display_errors':'stderr', 'display_startup_errors':'1',
                        'log_errors':'1', 'error_log':str(engine_path)}
        if control is None:
            assert not record['expired'] and record['status'] == 0 and not events and not extra and not streams['engine_log_base64']
        else:
            control_outcome(control, record, events, streams['stdout_base64'], extra, cases)
            engine_mirror(control, record['arguments'], streams['engine_log_base64'], extra)
        records.append({'path':str(path), 'sha256':hashlib.sha256(path.read_bytes()).hexdigest()})
    assert len(list(directory.glob('native-[0-9]*.json'))) == len(plans)
    return records


def parse(raw,pid):
    boots=[];events=[];remaining=[]
    for line in raw.splitlines(keepends=True):
        if line.startswith(b'LOW_LIST_BOOT '):boots.append(json.loads(line[len(b'LOW_LIST_BOOT '):]));continue
        if line.startswith(b'LOW_LIST_DIAGNOSTIC '):
            event=json.loads(line[len(b'LOW_LIST_DIAGNOSTIC '):]);assert event['pid']==pid and event['sequence']==len(events)+1
            for name in ['message_base64','file_base64']:
                value=base64.b64decode(event[name],validate=True);assert base64.b64encode(value).decode()==event[name]
            events.append(event);continue
        if line.strip():remaining.append(line)
    assert len(boots)==1 and boots[0]['pid']==pid
    return boots[0],events,b''.join(remaining)


def main():
    php=os.environ.get('PHP_BINARY','/Users/tomjaeger/Library/Application Support/Herd/bin/php83');minor=Path(php).name[-2:];assert minor in VERSIONS and php=='/Users/tomjaeger/Library/Application Support/Herd/bin/php'+minor
    assert hashlib.sha256((ROOT/'tests/.phpunit/phpunit-9.phar').read_bytes()).hexdigest()=='6b5235f282c6ccab3674ac27c5b1ddbd1da838e74bf07002ddcfd030d31298d7'
    parent=ROOT/'tests/.reports';assert not parent.is_symlink();parent.mkdir(mode=0o700,exist_ok=True);assert parent.resolve()==parent and parent.stat().st_uid==os.getuid() and not parent.stat().st_mode&0o022
    directory=Path(tempfile.mkdtemp(prefix='compat-',dir=parent));args=sys.argv[1:];listing=any(x in args for x in ['--help','-h','--version','--list-tests','--list-suites','--list-groups']);requested=None;clean=[];i=0
    while i<len(args):
        arg=args[i]
        if arg=='--log-junit' or arg.startswith('--log-junit='):
            assert requested is None
            if arg=='--log-junit':i+=1;value=args[i]
            else:value=arg.split('=',1)[1]
            requested=Path(value);requested=requested if requested.is_absolute() else ROOT/requested;requested=requested.parent.resolve()/requested.name;assert not requested.exists() and not requested.is_symlink() and requested.parent.stat().st_uid==os.getuid() and not requested.parent.stat().st_mode&0o022
        else:clean.append(arg)
        i+=1
    assert not listing or requested is None
    engine_path=directory/'engine-main.log';engine_fd=os.open(engine_path,os.O_CREAT|os.O_EXCL|os.O_RDWR|os.O_NOFOLLOW,0o600);os.fchmod(engine_fd,0o600)
    engine_before=os.fstat(engine_fd);engine_before={'dev':engine_before.st_dev,'ino':engine_before.st_ino,'size':engine_before.st_size}
    junit=directory/'junit.xml';command=[php,'-d','error_reporting=-1','-d','display_errors=stderr','-d','display_startup_errors=1','-d','auto_prepend_file='+str(ROOT/'tests/strict.php'),'-d','log_errors=1','-d','error_log='+str(engine_path),str(ROOT/'tests/.phpunit/phpunit-9.phar')]+clean
    if not listing:command+=['--log-junit',str(junit)]
    before=fingerprint();before_inputs=inputs();env=os.environ.copy();env['LOW_LIST_COMPAT_RUN']=str(directory);env['LOW_LIST_ENGINE_LOG']=str(engine_path);env.pop('LOW_LIST_XDEBUG_EXTENSION',None);env.pop('LOW_LIST_COVERAGE_DIRECTORY',None)
    with (directory/'stdout').open('x+b') as out,(directory/'stderr').open('x+b') as err:
        process=subprocess.Popen(command,cwd=ROOT,env=env,stdout=out,stderr=err,start_new_session=True);started=time.monotonic();expired=False;over_limit=False
        while process.poll() is None:
            expired=time.monotonic()-started>180
            over_limit=os.fstat(out.fileno()).st_size+os.fstat(err.fileno()).st_size+os.fstat(engine_fd).st_size>16*1024*1024
            if expired or over_limit:
                os.killpg(process.pid,signal.SIGKILL);process.wait();break
            time.sleep(.02)
        status=process.returncode;out.seek(0);err.seek(0);stdout=out.read();stderr=err.read()
    engine_after=os.fstat(engine_fd);engine_after={'dev':engine_after.st_dev,'ino':engine_after.st_ino,'size':engine_after.st_size}
    os.lseek(engine_fd,0,os.SEEK_SET);engine_chunks=[]
    while True:
        block=os.read(engine_fd,65536)
        if not block:break
        engine_chunks.append(block)
    engine_bytes=b''.join(engine_chunks)
    over_limit=over_limit or len(stdout)+len(stderr)+len(engine_bytes)>16*1024*1024
    os.close(engine_fd)
    execution={'command':command,'pid':process.pid,'status':status,'expired':expired,'output_limit':over_limit,'engine_log_path':str(engine_path),'engine_log_before':engine_before,'engine_log_after':engine_after,'engine_log_base64':base64.b64encode(engine_bytes).decode(),'stdout_bytes':len(stdout),'stderr_bytes':len(stderr)}
    (directory/'execution.json').write_text(json.dumps(execution,indent=2)+'\n')
    engine_identity(engine_path,engine_before,engine_after,engine_bytes)
    assert not expired and not over_limit
    boot,events,extra=parse(stderr,process.pid);assert boot=={'pid':process.pid,'binary':php,'php':VERSIONS[minor],'reporting':-1,'display_errors':'stderr','display_startup_errors':'1','log_errors':'1','error_log':str(engine_path)}
    assert before==fingerprint() and before_inputs==inputs();native=captures(directory,php,VERSIONS[minor]);valid=False;cases=[]
    if listing:valid=status==0 and not events and not extra and not engine_bytes
    elif junit.exists():
        cases=list(ET.parse(junit).iter('testcase'));issues=[x for case in cases for x in case if x.tag in ['error','failure','warning','skipped']];valid=bool(cases) and status in [0,1,2] and not extra and not engine_bytes
        if events and (status==0 or not issues):valid=False
    sys.stdout.buffer.write(stdout);sys.stderr.buffer.write(extra)
    if events:sys.stderr.buffer.write(b'\n'.join(line for line in stderr.splitlines() if line.startswith(b'LOW_LIST_DIAGNOSTIC '))+b'\n')
    receipt={'command':command,'pid':process.pid,'runtime':boot,'status':status,'valid':valid,'tests':len(cases),'diagnostics':events,'source':before,'inputs':before_inputs,'native':native,'junit':str(junit),'directory':str(directory),'engine':execution};(directory/'receipt.json').write_text(json.dumps(receipt,indent=2)+'\n');print('LOW_LIST_RUN='+str(directory),flush=True)
    if valid and requested is not None:
        with requested.open('xb') as stream:stream.write(junit.read_bytes())
    return status if valid else 70


if __name__=='__main__':
    try:sys.exit(main())
    except Exception as error:print('LOW_LIST_REFUSED: '+str(error),file=sys.stderr);sys.exit(70)
