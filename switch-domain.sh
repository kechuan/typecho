#!/usr/bin/env bash
set -euo pipefail

PRIMARY_BLOG="${PRIMARY_BLOG:-https://kechuan.dpdns.org}"
PRIMARY_FILE="${PRIMARY_FILE:-https://file.kechuan.dpdns.org}"
FALLBACK_BLOG="${FALLBACK_BLOG:-http://127.0.0.1:8080}"
FALLBACK_FILE="${FALLBACK_FILE:-http://127.0.0.1:8081}"

DB_PATH="/opt/typecho-data/blog.db"
CONFIG_INC="/opt/typecho/config.inc.php"
TOP_ROW="/opt/typecho/usr/themes/fuwari/modules/top-row.php"
EDITOR_JS="/opt/typecho/admin/editor-js.php"
NGINX_MAP="/etc/nginx/conf.d/typecho-map.conf"
FB_CONFIG="/opt/filebrowser/config.yaml"

usage() {
  cat <<USAGE
Usage:
  $0 status
  $0 primary
  $0 fallback
  $0 custom <blog_url> <file_url>

Examples:
  $0 fallback
  $0 custom https://blog.example.com https://file.example.com
  $0 custom http://node.example.com:8080 http://node.example.com:8081
USAGE
}

show_status() {
  echo "=== Typecho DB siteUrl ==="
  sqlite3 "${DB_PATH}" "SELECT name, value FROM typecho_options WHERE name='siteUrl';"
  echo "=== config.inc.php ==="
  grep -E "_defaultSiteUrl|_allowedBaseDomains|__TYPECHO_(SECURE|URL_PREFIX|DYNAMIC_SITE_URL)__" "${CONFIG_INC}" || true
  echo "=== top-row.php (文件存储) ==="
  grep -nE "_fileStorageFallback|文件存储" "${TOP_ROW}" -B 1 | head -n 8 || true
  echo "=== editor-js.php (打开文件存储) ==="
  grep -nE "_fileStorageFallback|打开文件存储" "${EDITOR_JS}" | head -n 5 || true
  echo "=== nginx typecho-map.conf ==="
  cat "${NGINX_MAP}"
  echo "=== filebrowser externalUrl / port ==="
  grep -E "port:|externalUrl:" "${FB_CONFIG}"
}

apply_urls() {
  local BLOG_URL="${1%/}"
  local FILE_URL="${2%/}"
  local IS_HTTPS="false"
  if [[ "${BLOG_URL}" == https://* ]]; then
    IS_HTTPS="true"
  fi

  python3 - "${BLOG_URL}" "${FILE_URL}" "${IS_HTTPS}" <<'PY'
import re, sqlite3, sys
from urllib.parse import urlparse

blog_url, file_url, is_https = sys.argv[1], sys.argv[2], sys.argv[3]
db_path = "/opt/typecho-data/blog.db"
config_inc = "/opt/typecho/config.inc.php"
top_row = "/opt/typecho/usr/themes/fuwari/modules/top-row.php"
editor_js = "/opt/typecho/admin/editor-js.php"
nginx_map = "/etc/nginx/conf.d/typecho-map.conf"
fb_config = "/opt/filebrowser/config.yaml"

# 1. SQLite siteUrl & users.url
conn = sqlite3.connect(db_path)
cur = conn.cursor()
cur.execute("UPDATE typecho_options SET value = ? WHERE name = 'siteUrl'", (blog_url,))
cur.execute("UPDATE typecho_users SET url = ? WHERE uid = 1", (blog_url,))
conn.commit()
conn.close()

# 2. config.inc.php (dynamic $_defaultSiteUrl + $_allowedBaseDomains, or legacy constants)
with open(config_inc, "r", encoding="utf-8") as f:
    s = f.read()
if "$_defaultSiteUrl" in s:
    s = re.sub(
        r"(\$_defaultSiteUrl\s*=\s*')[^']+(';)",
        rf"\g<1>{blog_url}\g<2>",
        s,
        count=1,
    )
    bp_tmp = urlparse(blog_url)
    if bp_tmp.scheme == "https" and bp_tmp.hostname and not re.search(r"(?:^|\.)altare\.global$", bp_tmp.hostname):
        base_dom_tmp = re.sub(r"^(?:blog|www)\.", "", bp_tmp.hostname.lower())
        m_arr = re.search(r"(\$_allowedBaseDomains\s*=\s*\[)([^\]]*)(\];)", s)
        if m_arr:
            existing = re.findall(r"'([^']+)'", m_arr.group(2))
            if base_dom_tmp not in existing:
                existing.append(base_dom_tmp)
                arr_body = ", ".join(f"'{d}'" for d in existing)
                s = s[:m_arr.start()] + f"{m_arr.group(1)}{arr_body}{m_arr.group(3)}" + s[m_arr.end():]
else:
    s = re.sub(
        r"define\('__TYPECHO_SECURE__',\s*(true|false)\);",
        f"define('__TYPECHO_SECURE__', {is_https});",
        s,
    )
    s = re.sub(
        r"define\('__TYPECHO_URL_PREFIX__',\s*'[^']*'\);",
        f"define('__TYPECHO_URL_PREFIX__', '{blog_url}');",
        s,
    )
with open(config_inc, "w", encoding="utf-8") as f:
    f.write(s)

# 3. top-row.php (fallback URL for dynamic 文件存储 links)
with open(top_row, "r", encoding="utf-8") as f:
    s = f.read()
if "$_fileStorageFallback" in s:
    s_new = re.sub(
        r"(\$_fileStorageFallback\s*=\s*')[^']+(';)",
        rf"\g<1>{file_url}\g<2>",
        s,
    )
else:
    s_new = re.sub(
        r'(<a\s+href=")[^"]+("(?:\s+[^>]*?)?target="_blank"\s+rel="noopener noreferrer"[^>]*>(?:(?!</a>).)*?文件存储)',
        rf'\g<1>{file_url}\g<2>',
        s,
        flags=re.S,
    )
with open(top_row, "w", encoding="utf-8") as f:
    f.write(s_new)

# 4. editor-js.php (fallback URL for dynamic 打开文件存储 link)
with open(editor_js, "r", encoding="utf-8") as f:
    s = f.read()
if "$_fileStorageFallback" in s:
    s_new = re.sub(
        r"(\$_fileStorageFallback\s*=\s*')[^']+(';)",
        rf"\g<1>{file_url}\g<2>",
        s,
        count=1,
    )
else:
    s_new = re.sub(
        r'(<a\s+href=")[^"]+("[^>]*>打开文件存储)',
        rf'\g<1>{file_url}\g<2>',
        s,
    )
with open(editor_js, "w", encoding="utf-8") as f:
    f.write(s_new)

# 5. Nginx typecho-map.conf (CORS allowlist for blog/file origins + extra custom domains)
bp = urlparse(blog_url)
fp = urlparse(file_url)
origins = {f"{bp.scheme}://{bp.netloc}", f"{fp.scheme}://{fp.netloc}"}
if bp.scheme == "https" and bp.hostname:
    base_dom = re.sub(r"^(blog|www)\.", "", bp.hostname)
    for sub in ("", "blog.", "file.", "www."):
        origins.add(f"https://{sub}{base_dom}")
for extra_dom in ("kechuan.net", "kechuan.dpdns.org"):
    for sub in ("", "blog.", "file.", "www."):
        origins.add(f"https://{sub}{extra_dom}")
escaped = "|".join(re.escape(o) for o in sorted(origins))
map_conf = f'''map $http_x_forwarded_proto $fastcgi_https {{
    default "";
    https "on";
}}
map $http_origin $cors_origin {{
    default "";
    "~^({escaped})$" $http_origin;
}}
'''
with open(nginx_map, "w", encoding="utf-8") as f:
    f.write(map_conf)

# 6. FileBrowser config.yaml externalUrl
with open(fb_config, "r", encoding="utf-8") as f:
    s = f.read()
s_new = re.sub(
    r'(externalUrl:\s*)"[^"]*"',
    rf'\g<1>"{file_url}"',
    s,
)
with open(fb_config, "w", encoding="utf-8") as f:
    f.write(s_new)

print(f"Switched successfully: blog={blog_url} (SECURE={is_https}), file={file_url}")
PY

  nginx -t
  if supervisorctl status >/dev/null 2>&1; then
    supervisorctl restart nginx filebrowser
  fi
}

cmd="${1:-status}"
case "${cmd}" in
  status)
    show_status
    ;;
  primary)
    apply_urls "${PRIMARY_BLOG}" "${PRIMARY_FILE}"
    ;;
  fallback)
    apply_urls "${FALLBACK_BLOG}" "${FALLBACK_FILE}"
    ;;
  custom)
    if [ $# -lt 3 ]; then usage; exit 1; fi
    apply_urls "$2" "$3"
    ;;
  *)
    usage
    exit 1
    ;;
esac
