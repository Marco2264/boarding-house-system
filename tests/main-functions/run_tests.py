"""Run the 67 release checks against an isolated copy of a Windows XAMPP project."""
import argparse
import csv
import hashlib
import io
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import subprocess as sp
import tempfile
import time
import zipfile
from contextlib import ExitStack
from datetime import datetime

MODULES = ["billing", "rooms", "payment_collection", "payment_ledger",
           "boarder_deletion", "booking_acceptance", "maintenance_transfers"]
HERE = Path(__file__).resolve().parent


def free_port():
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        return sock.getsockname()[1]


def wait_ready(process, port):
    for _ in range(150):
        if process.poll() is not None:
            raise RuntimeError("Test service exited before becoming ready")
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=0.2):
                return
        except OSError:
            time.sleep(0.1)
    raise TimeoutError("Test service did not become ready")


def stop(process):
    if process.poll() is None:
        process.terminate()
        try:
            process.wait(10)
        except sp.TimeoutExpired:
            process.kill()
            process.wait()


def prepare_source(repo, revision, src):
    def git(*args):
        return sp.check_output(["git", "-C", str(repo), *args])
    commit = git("rev-parse", "--verify", revision + "^{commit}").decode().strip()
    archive = git("archive", "--format=zip", commit)
    with zipfile.ZipFile(io.BytesIO(archive)) as snapshot:
        snapshot.extractall(src)
    functions = set()
    pattern = r"\bfunction\s+(\w+)\s*\([^)]*\)\s*(?::\s*[?\w|]+)?\s*\{"
    for module in MODULES:
        file = src / "includes" / (module + ".php")
        def probe(match):
            name = module + "::" + match[1]
            functions.add(name)
            return match[0] + " file_put_contents(getenv('MF_HITS'), '" + name + "' . PHP_EOL, FILE_APPEND | LOCK_EX); "
        file.write_text(re.sub(pattern, probe, file.read_text(encoding="utf-8-sig")), encoding="utf-8")
    if len(functions) != 48:
        raise RuntimeError("Unexpected coverage denominator for the assessment build")
    # Local address fixtures keep the suite independent of third-party catalog servers.
    cache = src / "config/catalog-cache"
    cache.mkdir(exist_ok=True)
    for route, code, label in [
        ("provinces/", "098300000", "Test province"),
        ("provinces/098300000/cities-municipalities/", "098301000", "Test city"),
        ("cities-municipalities/098301000/barangays/", "098301001", "Test barangay"),
    ]:
        digest = hashlib.sha256(("https://psgc.gitlab.io/api/" + route).encode()).hexdigest()
        (cache / (digest + ".json")).write_text(json.dumps([dict(code=code, name=label)]))
    return commit, functions


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--repo", type=Path, default=Path.cwd(), help="Git checkout of boarding-house-system")
    parser.add_argument("--revision", default="HEAD", help="Git revision to test")
    parser.add_argument("--xampp", type=Path, default=Path("C:/xampp"))
    parser.add_argument("--output", type=Path, default=Path("test-results"))
    args = parser.parse_args()
    out = args.output.resolve() / datetime.now().strftime("%Y%m%d-%H%M%S-%f")
    out.mkdir(parents=True)
    mysql_bin = args.xampp.resolve() / "mysql/bin"
    mysql = str(mysql_bin / "mysql.exe")
    php = str(args.xampp.resolve() / "php/php.exe")
    node = shutil.which("node")
    if not node:
        parser.error("Node.js is required for the Playwright browser driver")
    sp.run([node, "-e", "require('playwright')"], cwd=HERE, check=True)
    with ExitStack() as stack:
        tmp = Path(stack.enter_context(tempfile.TemporaryDirectory(prefix="mfqa-")))
        web = tmp / "web"
        src = web / "boarding-house-system"
        src.mkdir(parents=True)
        commit, functions = prepare_source(args.repo, args.revision, src)
        data = tmp / "database"
        sp.run([str(mysql_bin / "mysql_install_db.exe"), "--datadir=" + str(data)], check=True, stdout=sp.DEVNULL)
        port = free_port()
        log = stack.enter_context((out / "database.log").open("wb"))
        dbserver = sp.Popen([str(mysql_bin / "mysqld.exe"), "--no-defaults", "--datadir="+str(data),
                             "--port="+str(port), "--bind-address=127.0.0.1"],stdout=log,stderr=log)
        stack.callback(stop, dbserver)
        wait_ready(dbserver, port)
        address = ["--no-defaults","--protocol=TCP","-h127.0.0.1","-P"+str(port)]
        # Verify the responding server owns the temporary data directory before writing.
        actual = sp.check_output([mysql,*address,"-uroot","-BN","-e","SELECT @@datadir"],text=True).strip()
        if Path(actual).resolve() != data.resolve():
            raise RuntimeError("Refusing to use a database outside the temporary directory")
        db = "mfqa_" + secrets.token_hex(6)
        pw, admin = secrets.token_hex(20), secrets.token_hex(16)
        sp.run([mysql,*address,"-uroot","-e",f"CREATE DATABASE {db}; CREATE USER '{db}'@'localhost' IDENTIFIED BY '{pw}'; GRANT ALL ON {db}.* TO '{db}'@'localhost'"],check=True)
        cfg = tmp / "config.php"
        cfg.write_text(f"<?php return ['DB_HOST'=>'127.0.0.1','DB_PORT'=>{port},'DB_NAME'=>'{db}','DB_USER'=>'{db}','DB_PASSWORD'=>'{pw}','APP_BASE'=>'/boarding-house-system'];")
        ini = tmp / "ini"
        ini.mkdir()
        (ini/"sessions.ini").write_text('session.save_path="'+tmp.as_posix()+'"')
        hits = tmp / "hits"
        http = free_port()
        env = dict(os.environ, APP_CONFIG_FILE=str(cfg), PHP_INI_SCAN_DIR=str(ini), MF_HITS=str(hits),
                   PHP_BINARY=php, MYSQL_CLIENT=mysql, MYSQL_TCP_PORT=str(port), MYSQL_PWD=pw, QADB=db, QAPASS=admin,
                   URL=f"http://127.0.0.1:{http}/boarding-house-system/", OUTPUT=str(out/"case-results.json"))
        with (src/"database.sql").open("rb") as schema:
            sp.run([mysql,*address,"-u"+db,db],stdin=schema,env=env,check=True)
        tables = ("rooms","boarders","payments","users")
        query = "SELECT "+"+".join("(SELECT COUNT(*) FROM "+t+")" for t in tables)
        if sp.check_output([mysql,*address,"-u"+db,db,"-BN","-e",query],env=env,text=True).strip()!="0":
            raise RuntimeError("The initial business records must be empty")
        sp.run([php,"scripts/create_admin.php"],cwd=src,env=dict(env,BOOTSTRAP_USERNAME="qaadmin",BOOTSTRAP_PASSWORD=admin),check=True)
        hits.write_text("")
        service = sp.Popen([php,"-S",f"127.0.0.1:{http}","-t",str(web)],cwd=src,env=env,stdout=sp.DEVNULL,stderr=sp.DEVNULL)
        stack.callback(stop, service)
        wait_ready(service, http)
        port2 = free_port()
        env['SECOND']=f"http://127.0.0.1:{port2}/boarding-house-system/"
        second=sp.Popen([php,"-S",f"127.0.0.1:{port2}","-t",str(web)],cwd=src,env=env,stdout=sp.DEVNULL,stderr=sp.DEVNULL)
        stack.callback(stop,second)
        wait_ready(second,port2)
        sp.run([node,str(HERE/"main-functions.cjs")],cwd=src,env=env,check=True,timeout=240)
        cases = json.loads((out/"case-results.json").read_text(encoding="utf-8"))
        expected = {f"MF-{i:02}" for i in range(1,21)} | {f"UI-{i:02}" for i in range(1,24)}
        expected.update("FR1 FR10 NFR2 NFR10 FR2 DEL-HISTORY FR4 FR5 FR8 FR6 FR12 FR11 FR14 FR7 NFR3 NFR5 NFR7 FR15 NFR8".split())
        if len(cases) != len(expected) or {row["id"] for row in cases} != expected:
            raise RuntimeError("Incomplete case register")
        # Exercise the existing integration fixtures against the same disposable database.
        checks = [
            ("booking_acceptance", "FR8 FR9"),
            ("relocation_billing", "FR6 FR11 FR13"),
            ("payment_collection", "FR6 FR7"),
            ("moveout_refunds", "FR14"),
            ("next_due_payments", "FR6 FR13"),
        ]
        for number, (script, requirements) in enumerate(checks, 21):
            result = sp.run([php, f"scripts/test_{script}.php"], cwd=src, env=env,
                            capture_output=True, text=True, encoding="utf-8", errors="replace", timeout=60)
            output = (result.stdout + result.stderr).strip()
            ok = result.returncode == 0 and result.stdout.strip() and not re.search(
                r"fatal error|warning:|^FAIL|^SKIP", output, re.I | re.M)
            cases.append(dict(id=f"MF-{number}", status="Pass" if ok else "Failed",
                              actual=f"{requirements} ({script}) " + output))
        (out/"case-results.json").write_text(json.dumps(cases, indent=2), encoding="utf-8")
        entered = set(hits.read_text().splitlines())
        if not entered <= functions or not functions:
            raise RuntimeError("Invalid coverage inventory")
        percent = round(100*len(entered)/len(functions),2)
        coverage = dict(commit=commit, metric="Function entries across browser and integration checks",
                        entered=len(entered),denominator=len(functions),percentage=percent,
                        functions={name:name in entered for name in sorted(functions)})
        (out/"core-coverage.json").write_text(json.dumps(coverage,indent=2))
        with (out/"case-register.csv").open("w",newline="",encoding="utf-8-sig") as file:
            writer=csv.DictWriter(file,fieldnames=["id","status","actual"])
            writer.writeheader()
            writer.writerows(cases)
        passed=sum(row["status"]=="Pass" for row in cases)
        print(f"{passed}/{len(cases)} cases passed. Core functions: {len(entered)}/{len(functions)} ({percent}%).")
        print("Evidence:",out)
        return 0 if passed==len(cases) else 1


if __name__=="__main__":
    raise SystemExit(main())
