#!/usr/bin/env bash
# PHP environment detector for the project backend (api/).
#
# Usage:
#   bash demo/check-php/check-php.sh            # human-readable report
#   bash demo/check-php/check-php.sh --json     # machine-readable JSON report
#
# Checks: php executable, version >= 7.4, loaded php.ini, required extensions
# (pdo_sqlite or pdo_mysql depending on DB driver, mbstring, openssl, curl,
# json, session), project files, api/storage writability, TCP port 8000.
#
# Exit code: 0 = no FAIL (warnings allowed), 1 = at least one FAIL.
# Target: Linux (bash 4+). Also works in Git Bash / macOS bash with coreutils.

JSON=0
for arg in "$@"; do
    case "$arg" in
        --json) JSON=1 ;;
        -h|--help)
            sed -n '2,14p' "$0" | sed 's/^# \{0,1\}//'
            exit 0
            ;;
        *)
            printf 'Unknown argument: %s\n' "$arg" >&2
            exit 2
            ;;
    esac
done

STATUS=()
ITEM=()
DETAIL=()
ADVICE=()

add_result() {
    STATUS+=("$1")
    ITEM+=("$2")
    DETAIL+=("$3")
    ADVICE+=("${4:-}")
}

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$SCRIPT_DIR/../.." && pwd)"

PHP_BIN=""
PHP_SOURCE=""
VER_RAW=""
INI_PATH=""
DRIVER="sqlite"
DRIVER_SOURCE="default (api/config.php)"

# ---------- 1. PHP executable ----------
if command -v php >/dev/null 2>&1; then
    PHP_BIN="$(command -v php)"
    PHP_SOURCE="PATH"
else
    for cand in /usr/bin/php /usr/local/bin/php /usr/local/php/bin/php /opt/php/bin/php "$HOME/php/php"; do
        if [ -x "$cand" ] && [ ! -d "$cand" ]; then
            PHP_BIN="$cand"
            PHP_SOURCE="common location"
            break
        fi
    done
fi

if [ -z "$PHP_BIN" ]; then
    add_result "FAIL" "PHP executable" "php not found in PATH or common install locations" \
        "Install PHP 7.4+ (see demo/php-install.md; Debian/Ubuntu: sudo apt install php-cli php-mbstring php-curl php-sqlite3 php-mysql; RHEL: sudo dnf install php-cli php-mbstring php-pdo php-curl php-mysqlnd php-sqlite3)."
else
    if [ "$PHP_SOURCE" = "PATH" ]; then
        add_result "PASS" "PHP executable" "$PHP_BIN (found in PATH)"
    else
        PHP_DIR_TMP="$(dirname "$PHP_BIN")"
        add_result "WARN" "PHP executable" "$PHP_BIN (found in common location, but NOT in PATH)" \
            "Add its directory to PATH (e.g. export PATH=\"$PHP_DIR_TMP:\$PATH\" in ~/.bashrc) so typing php works."
    fi
fi

# ---------- 2. PHP version + 3. php.ini + 4. extensions ----------
if [ -n "$PHP_BIN" ]; then
    VER_RAW="$("$PHP_BIN" -r 'echo PHP_VERSION;' 2>/dev/null | head -n1 | tr -d '\r\n')"

    if [ -z "$VER_RAW" ]; then
        add_result "FAIL" "PHP version" "failed to execute php -r 'echo PHP_VERSION;'" \
            "php binary may be broken or missing shared libraries; reinstall the PHP CLI package."
    else
        if "$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "7.4", ">=") ? 0 : 1);' >/dev/null 2>&1; then
            if "$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "8.0", "<") ? 0 : 1);' >/dev/null 2>&1; then
                add_result "WARN" "PHP version" "$VER_RAW (supported, but PHP 7.4 is end-of-life)" \
                    "Consider upgrading to PHP 8.2+ (distro package or sury.org/ondrej PPA on Debian/Ubuntu)."
            else
                add_result "PASS" "PHP version" "$VER_RAW (>= 7.4)"
            fi
        else
            add_result "FAIL" "PHP version" "$VER_RAW (requires >= 7.4)" \
                "Upgrade PHP to 8.2+ and make sure the CLI binary is the new version (update-alternatives / PATH order)."
        fi
    fi

    # php.ini
    INI_PATH="$("$PHP_BIN" --ini 2>/dev/null | sed -n 's/^Loaded Configuration File:[[:space:]]*//p' | head -n1 | tr -d '\r' | sed 's/[[:space:]]*$//')"
    if [ -z "$INI_PATH" ] || [ "$INI_PATH" = "(none)" ]; then
        add_result "FAIL" "php.ini" "no php.ini loaded" \
            "Create php.ini for the CLI SAPI (e.g. /etc/php/8.x/cli/php.ini on Debian/Ubuntu, /etc/php.ini on RHEL) and enable required extensions."
    elif [ -f "$INI_PATH" ]; then
        add_result "PASS" "php.ini" "$INI_PATH"
    else
        add_result "WARN" "php.ini" "$INI_PATH (reported by php --ini, but file not found)" \
            "Check permissions or recreate php.ini from php.ini-development / package default."
    fi

    # extensions
    EXT_LIST="$("$PHP_BIN" -m 2>/dev/null | tr '[:upper:]' '[:lower:]' | tr -d '\r' | sed 's/[[:space:]]*$//' | sed '/^$/d')"
    has_ext() { printf '%s\n' "$EXT_LIST" | grep -qx "$1"; }

    # DB driver: env > api/config.local.php > api/config.php > default sqlite
    CFG_FILE="$ROOT/api/config.php"
    if [ -f "$ROOT/api/config.local.php" ]; then
        CFG_FILE="$ROOT/api/config.local.php"
        DRIVER_SOURCE="api/config.local.php"
    fi
    if [ -f "$CFG_FILE" ]; then
        DRIVER_LINE="$(grep -E "^[[:space:]]*'driver'[[:space:]]*=>[[:space:]]*'(sqlite|mysql)'" "$CFG_FILE" | tail -n1)"
        case "$DRIVER_LINE" in
            *"'mysql'"*) DRIVER="mysql" ;;
            *"'sqlite'"*) DRIVER="sqlite" ;;
        esac
    fi
    if [ -n "${GC_DB_DRIVER:-}" ]; then
        DRIVER="$(printf '%s' "$GC_DB_DRIVER" | tr '[:upper:]' '[:lower:]')"
        DRIVER_SOURCE="env GC_DB_DRIVER"
    fi

    if [ "$DRIVER" = "mysql" ]; then
        DB_EXT="pdo_mysql"
    else
        DB_EXT="pdo_sqlite"
    fi
    REQ_EXTS=(pdo "$DB_EXT" mbstring openssl curl json session)

    MISSING=()
    for e in "${REQ_EXTS[@]}"; do
        if ! has_ext "$e"; then
            MISSING+=("$e")
        fi
    done
    if [ "${#MISSING[@]}" -eq 0 ]; then
        add_result "PASS" "PHP extensions" "all present: ${REQ_EXTS[*]}"
    else
        FIX=""
        for e in "${MISSING[@]}"; do
            if [ -z "$FIX" ]; then
                FIX="extension=$e"
            else
                FIX="$FIX; extension=$e"
            fi
        done
        add_result "FAIL" "PHP extensions" "missing: ${MISSING[*]}" \
            "Install / enable them in php.ini or via distro packages (Debian/Ubuntu: php-mbstring php-curl php-sqlite3 php-mysql; RHEL: php-mbstring php-pdo php-curl php-mysqlnd php-sqlite3). Current ini lines to add: $FIX"
    fi

    add_result "INFO" "DB driver" "$DRIVER ($DRIVER_SOURCE)"
fi

# ---------- 5. Project files ----------
MISSING_FILES=()
for f in "api/config.php" "api/lib/bootstrap.php" "api/auth/login.php" "api/tools/set_role.php"; do
    if [ ! -f "$ROOT/$f" ]; then
        MISSING_FILES+=("$f")
    fi
done
if [ "${#MISSING_FILES[@]}" -eq 0 ]; then
    add_result "PASS" "Project files" "api/ found under $ROOT"
else
    add_result "FAIL" "Project files" "missing: ${MISSING_FILES[*]}" \
        "Run this script from the project folder (demo/check-php/check-php.sh), not from a copied location."
fi

# ---------- 6. api/storage writability ----------
STORAGE_DIR="$ROOT/api/storage"
if [ -d "$STORAGE_DIR" ]; then
    PROBE="$STORAGE_DIR/.write-test-$$-$(date +%s).tmp"
    if ( : > "$PROBE" ) 2>/dev/null; then
        rm -f "$PROBE" 2>/dev/null
        add_result "PASS" "api/storage" "directory exists and is writable"
    else
        rm -f "$PROBE" 2>/dev/null
        add_result "FAIL" "api/storage" "directory exists but is NOT writable" \
            "Grant write permission: chown -R www-data:www-data api/storage (or your web/PHP user), chmod 755 api/storage."
    fi
else
    add_result "FAIL" "api/storage" "directory not found" \
        "Restore api/storage (with .htaccess and .gitkeep)."
fi

# ---------- 7. Port 8000 ----------
PORT_BUSY=0
if (exec 3<>/dev/tcp/127.0.0.1/8000) 2>/dev/null; then
    PORT_BUSY=1
fi
if [ "$PORT_BUSY" -eq 1 ]; then
    add_result "WARN" "Port 8000" "already in use" \
        "Start on another port instead: php -S 127.0.0.1:8010 (then open http://127.0.0.1:8010/)."
else
    add_result "PASS" "Port 8000" "free (php -S 127.0.0.1:8000 can start)"
fi

# ---------- Summary ----------
PASS_N=0
WARN_N=0
FAIL_N=0
for s in "${STATUS[@]}"; do
    case "$s" in
        PASS) PASS_N=$((PASS_N + 1)) ;;
        WARN) WARN_N=$((WARN_N + 1)) ;;
        FAIL) FAIL_N=$((FAIL_N + 1)) ;;
    esac
done
if [ "$FAIL_N" -eq 0 ]; then
    OK=1
    EXIT_CODE=0
else
    OK=0
    EXIT_CODE=1
fi

json_escape() {
    printf '%s' "$1" | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g' | tr -d '\r' | tr '\t' ' ' | tr '\n' ' '
}

if [ "$JSON" -eq 1 ]; then
    if [ "$OK" -eq 1 ]; then OK_JSON="true"; else OK_JSON="false"; fi
    if [ -n "$PHP_BIN" ] && [ "$PHP_SOURCE" = "PATH" ]; then PHP_IN_PATH_JSON="true"; else PHP_IN_PATH_JSON="false"; fi
    printf '{\n'
    printf '  "ok": %s,\n' "$OK_JSON"
    printf '  "generatedAt": "%s",\n' "$(date '+%Y-%m-%d %H:%M:%S')"
    printf '  "projectRoot": "%s",\n' "$(json_escape "$ROOT")"
    printf '  "phpExe": "%s",\n' "$(json_escape "$PHP_BIN")"
    printf '  "phpVersion": "%s",\n' "$(json_escape "$VER_RAW")"
    printf '  "phpInPath": %s,\n' "$PHP_IN_PATH_JSON"
    printf '  "phpIni": "%s",\n' "$(json_escape "$INI_PATH")"
    printf '  "dbDriver": "%s",\n' "$(json_escape "$DRIVER")"
    printf '  "passed": %d,\n' "$PASS_N"
    printf '  "warnings": %d,\n' "$WARN_N"
    printf '  "failed": %d,\n' "$FAIL_N"
    printf '  "results": [\n'
    LAST_INDEX=$(( ${#STATUS[@]} - 1 ))
    for i in "${!STATUS[@]}"; do
        SEP=","
        if [ "$i" -eq "$LAST_INDEX" ]; then SEP=""; fi
        printf '    {"status": "%s", "item": "%s", "detail": "%s", "advice": "%s"}%s\n' \
            "$(json_escape "${STATUS[$i]}")" \
            "$(json_escape "${ITEM[$i]}")" \
            "$(json_escape "${DETAIL[$i]}")" \
            "$(json_escape "${ADVICE[$i]}")" \
            "$SEP"
    done
    printf '  ]\n}\n'
    exit "$EXIT_CODE"
fi

# Text report
USE_COLOR=0
if [ -t 1 ] && [ -z "${NO_COLOR:-}" ]; then USE_COLOR=1; fi
C_RESET=""; C_GREEN=""; C_YELLOW=""; C_RED=""; C_CYAN=""; C_DIM=""; C_BOLD=""
if [ "$USE_COLOR" -eq 1 ]; then
    C_RESET=$'\033[0m'; C_GREEN=$'\033[32m'; C_YELLOW=$'\033[33m'
    C_RED=$'\033[31m'; C_CYAN=$'\033[36m'; C_DIM=$'\033[90m'; C_BOLD=$'\033[1m'
fi

printf '\n%sPHP environment check (api/ backend)%s\n' "$C_BOLD" "$C_RESET"
printf '%s\n' "------------------------------------------------------------------"
for i in "${!STATUS[@]}"; do
    case "${STATUS[$i]}" in
        PASS) COL="$C_GREEN" ;;
        WARN) COL="$C_YELLOW" ;;
        FAIL) COL="$C_RED" ;;
        INFO) COL="$C_CYAN" ;;
        *)    COL="$C_RESET" ;;
    esac
    printf '%s[%s]%s %-18s %s\n' "$COL" "${STATUS[$i]}" "$C_RESET" "${ITEM[$i]}" "${DETAIL[$i]}"
    if [ -n "${ADVICE[$i]}" ]; then
        printf '%s       -> %s%s\n' "$C_DIM" "${ADVICE[$i]}" "$C_RESET"
    fi
done
printf '%s\n' "------------------------------------------------------------------"
if [ "$OK" -eq 1 ]; then
    printf '%sResult: OK  (%d passed, %d warnings)%s\n' "$C_GREEN" "$PASS_N" "$WARN_N" "$C_RESET"
    printf '%sNext: cd to the project root and run:  php -S 127.0.0.1:8000%s\n' "$C_DIM" "$C_RESET"
else
    printf '%sResult: FAILED  (%d passed, %d warnings, %d failed)%s\n' "$C_RED" "$PASS_N" "$WARN_N" "$FAIL_N" "$C_RESET"
    printf '%sFix the FAIL items above, then run this script again.%s\n' "$C_DIM" "$C_RESET"
fi
printf '\n'
exit "$EXIT_CODE"
