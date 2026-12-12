#!/usr/bin/env python3
"""Render a dedicated Nginx site. Does not write /etc, reload, or obtain TLS certificates."""
import argparse
import re

ROLES = {"admin":"spa", "manager":"pwa", "teacher":"pwa", "student":"pwa", "parent":"spa", "public":"spa"}

def safe_path(value):
    if not re.fullmatch(r"/[A-Za-z0-9_./-]+", value) or ".." in value.split("/"):
        raise ValueError("Invalid absolute path")
    return value.rstrip("/")

def render(domain, root, socket, cert, key, deploy_public=True):
    if not re.fullmatch(r"[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+", domain):
        raise ValueError("Invalid DNS domain")
    root, socket, cert, key = map(safe_path, (root, socket, cert, key))
    roles = {r: mode for r, mode in ROLES.items() if deploy_public or r != "public"}
    hosts = {r:domain if r=="public" else r+"."+domain for r in roles}
    hosts["api"]="api."+domain
    servers = [f"""server {{
    listen 80;
    server_name {' '.join(hosts.values())};
    return 301 https://$host$request_uri;
}}"""]
    def header(host, document_root):
        return f"""server {{
    listen 443 ssl;
    server_name {host};
    ssl_certificate {cert};
    ssl_certificate_key {key};
    ssl_protocols TLSv1.2 TLSv1.3;
    root {document_root};
    index index.html;
    add_header X-Content-Type-Options nosniff always;
    add_header Referrer-Policy no-referrer always;"""
    servers.append(header(hosts["api"],root+"/current/backend/public")+f"""
    client_max_body_size 2m;
    location / {{
        try_files $uri /index.php?$query_string;
    }}
    location = /index.php {{
        internal;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root/index.php;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        fastcgi_param HTTPS on;
        fastcgi_param HTTP_PROXY "";
        fastcgi_pass unix:{socket};
    }}
    location ~ \\.php$ {{ return 404; }}
    location ~ /\\. {{ return 404; }}
}}""")
    for role,mode in roles.items():
        dist=f"frontend/apps/{role}/dist/{mode}"
        servers.append(header(hosts[role],f"{root}/current/{dist}")+f"""
    location ^~ /assets/ {{
        alias {root}/shared/assets/{role}/;
        add_header Cache-Control "public, max-age=31536000, immutable";
        add_header X-Content-Type-Options nosniff always;
        add_header Referrer-Policy no-referrer always;
    }}
    location = /release.json {{
        alias {root}/published/{dist}/release.json;
        add_header Cache-Control "no-store" always;
        add_header X-Content-Type-Options nosniff always;
        add_header Referrer-Policy no-referrer always;
    }}
    location = /runtime-config.json {{
        add_header Cache-Control "no-store" always;
        add_header X-Content-Type-Options nosniff always;
        add_header Referrer-Policy no-referrer always;
    }}
    location ~ ^/(workbox-[a-fA-F0-9]+\\.js)$ {{
        alias {root}/shared/workbox/{role}/$1;
        add_header Cache-Control "public, max-age=31536000, immutable";
        add_header X-Content-Type-Options nosniff always;
    }}
    location ~ ^/(index\\.html|sw\\.js|manifest\\.json)$ {{
        add_header Cache-Control "no-cache" always;
        add_header X-Content-Type-Options nosniff always;
        add_header Referrer-Policy no-referrer always;
        try_files $uri =404;
    }}
    location ~ /\\. {{ return 404; }}
    location / {{ try_files $uri $uri/ /index.html; }}
}}""")
    return "\n\n".join(servers)+"\n"

if __name__ == "__main__":
    p=argparse.ArgumentParser()
    p.add_argument("--domain",required=True)
    p.add_argument("--root",default="/opt/yadolia")
    p.add_argument("--php-socket",required=True)
    p.add_argument("--cert",required=True)
    p.add_argument("--key",required=True)
    p.add_argument("--no-public", action="store_true")
    args=p.parse_args()
    print(render(args.domain,args.root,args.php_socket,args.cert,args.key,not args.no_public),end="")
