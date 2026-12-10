#!/usr/bin/env python3
"""Create first production environment once. Never print or overwrite credentials."""
import argparse
import base64
import getpass
import os
import re
import secrets
from pathlib import Path

def write_exclusive(path, lines, mode):
    with os.fdopen(os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, mode), "w") as file:
        file.write("\n".join(lines)+"\n")
    os.chmod(path, mode)

def initialize(shared, domain, name, user, password, host="127.0.0.1", port=3306):
    if not re.fullmatch(r"[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+", domain):
        raise ValueError("Invalid domain")
    if not all(re.fullmatch(r"[a-zA-Z0-9_]+", v) for v in (name,user)):
        raise ValueError("Invalid database name/user")
    if not re.fullmatch(r"[A-Za-z0-9_.-]{16,128}", password):
        raise ValueError("Use a strong URL-safe password, e.g. openssl rand -hex 24")
    if not re.fullmatch(r"[a-zA-Z0-9.-]+",host) or not 1<=port<=65535:
        raise ValueError("Invalid database endpoint")
    env, backup = shared/"backend.env", shared/"mysql-backup.cnf"
    if env.exists() or backup.exists() or env.is_symlink() or backup.is_symlink():
        raise FileExistsError("Existing environment or backup config; never overwrite")
    key = "base64:"+base64.b64encode(secrets.token_bytes(32)).decode()
    lines = ["APP_NAME=Yadolia","APP_ENV=production","APP_KEY="+key,"APP_DEBUG=false","APP_URL=https://api."+domain,
             "APP_LOCALE=fa","APP_FALLBACK_LOCALE=en","LOG_CHANNEL=daily","LOG_LEVEL=warning",
             "DB_CONNECTION=mysql","DB_HOST="+host,"DB_PORT="+str(port),"DB_DATABASE="+name,"DB_USERNAME="+user,"DB_PASSWORD="+password,
             "SESSION_DRIVER=database","SESSION_LIFETIME=120","SESSION_ENCRYPT=true","SESSION_SECURE_COOKIE=true","SESSION_SAME_SITE=lax",
             "CACHE_STORE=database","QUEUE_CONNECTION=database","YADOLIA_STUDENT_LINK_DAYS=30"]
    for role in ["admin","manager","teacher","student","parent","public"]:
        lines.append("YADOLIA_"+role.upper()+"_ORIGIN=https://"+(domain if role=="public" else role+"."+domain))
    write_exclusive(env,lines,0o640)
    try:
        write_exclusive(backup,["[client]","host="+host,"port="+str(port),"user="+user,"password="+password],0o600)
    except Exception:
        env.unlink()
        raise

if __name__=="__main__":
    p=argparse.ArgumentParser()
    p.add_argument("--shared",type=Path,default=Path("/opt/yadolia/shared"))
    p.add_argument("--domain",required=True)
    p.add_argument("--database",default="yadolia")
    p.add_argument("--user",default="yadolia")
    p.add_argument("--host",default="127.0.0.1")
    p.add_argument("--port",type=int,default=3306)
    a=p.parse_args()
    password=getpass.getpass("MySQL application password: ")
    if password!=getpass.getpass("Confirm password: "):
        raise SystemExit("Passwords do not match")
    initialize(a.shared,a.domain,a.database,a.user,password,a.host,a.port)
    print("Created persistent environment and backup client file.")
