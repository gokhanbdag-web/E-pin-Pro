#!/usr/bin/env bash
set -Eeuo pipefail

STAGING="/opt/epin-pro-staging"
LIVE="/home/epin.kodvadisi.com.tr/public_html"
BASE="/opt/epin-pro-deploy"
PHP="/usr/local/lsws/lsphp85/bin/php"
OWNER="epink6945"
GROUP="epink6945"
REPO="https://github.com/gokhanbdag-web/E-pin-Pro.git"
LOG="$BASE/deploy.log"
LOCK="$BASE/deploy.lock"

[[ "$(id -un)" == "$OWNER" ]] || { echo "Wrong deployment user"; exit 1; }
mkdir -p "$BASE"
exec >>"$LOG" 2>&1
echo
echo "=== DEPLOY $(date -Is) ==="

exec 9>"$LOCK"
if ! flock 9; then
    echo "ATLANDI: Başka bir dağıtım zaten çalışıyor."
    exit 0
fi

fail() {
    local code=$?
    echo "HATA: Dağıtım başarısız (exit=$code), zaman=$(date -Is)"
    exit "$code"
}
trap fail ERR

for command in git rsync flock curl; do
    command -v "$command" >/dev/null 2>&1 || {
        echo "Eksik komut: $command"
        exit 1
    }
done
[[ -x "$PHP" ]] || { echo "PHP CLI bulunamadı: $PHP"; exit 1; }
[[ -d "$LIVE" ]] || { echo "Canlı dizin bulunamadı: $LIVE"; exit 1; }

if [[ ! -d "$STAGING/.git" ]]; then
    git clone --branch main --single-branch "$REPO" "$STAGING"
fi

git -C "$STAGING" remote set-url origin "$REPO"
git -C "$STAGING" fetch --prune origin main
git -C "$STAGING" checkout -B main origin/main
git -C "$STAGING" reset --hard origin/main

# runuser may inherit an inaccessible /root working directory.
cd "$STAGING"

# Keep the server-side runner current without exposing it in the web root.
install -m 750 "$STAGING/ops/deploy.sh" "$BASE/deploy.sh.next"
mv -f "$BASE/deploy.sh.next" "$BASE/deploy.sh"
if [[ "$(id -u)" -eq 0 ]]; then
    chown "$OWNER:$GROUP" "$BASE/deploy.sh"
fi

COMMIT="$(git -C "$STAGING" rev-parse --short HEAD)"
echo "KAYNAK: main @ $COMMIT"

echo "KONTROL: Staging PHP dosyaları denetleniyor."
while IFS= read -r -d '' file; do
    "$PHP" -n -l "$file" >/dev/null
done < <(find "$STAGING" -type f -name '*.php' -not -path "$STAGING/.git/*" -print0)
echo "BAŞARILI: Staging PHP sözdizimi kontrolü."

echo "DAĞITIM: Dosyalar canlı dizine aktarılıyor."
rsync -rlptDz \
    --exclude='/config.php' \
    --include='/storage/.htaccess' \
    --exclude='/storage/*' \
    --include='/uploads/.htaccess' \
    --exclude='/uploads/*' \
    --exclude='/deploy-hook.php' \
    --exclude='/.git/' \
    --exclude='/.github/' \
    --exclude='/tests/' \
    --exclude='/ops/' \
    --exclude='/README.md' \
    --exclude='/.gitignore' \
    "$STAGING/" "$LIVE/"

install -m 640 "$STAGING/deploy-hook.php" "$LIVE/deploy-hook.php"

echo "KONTROL: Canlı PHP dosyaları denetleniyor."
"$PHP" -n -l "$LIVE/index.php"
"$PHP" -n -l "$LIVE/deploy-hook.php"
find "$LIVE" -type d -not -path "$LIVE/storage*" -not -path "$LIVE/uploads*" -exec chmod 755 {} +
find "$LIVE" -type f -not -path "$LIVE/storage/*" -not -path "$LIVE/uploads/*" -not -path "$LIVE/config.php" -exec chmod 644 {} +
for persistent in "$LIVE/storage" "$LIVE/uploads"; do
    if [[ -d "$persistent" ]]; then
        find "$persistent" -type d -exec chmod 750 {} +
        find "$persistent" -type f -exec chmod 640 {} +
    fi
done
chmod 640 "$LIVE/deploy-hook.php"

if [[ "$(id -u)" -eq 0 ]]; then
    chown "$OWNER:$GROUP" "$LIVE"
    find "$LIVE" -mindepth 1 -maxdepth 1 ! -name storage ! -name uploads -exec chown -R "$OWNER:$GROUP" {} +
    chown "$OWNER:$GROUP" "$BASE" "$BASE/deploy.sh" "$LOG" "$LOCK" 2>/dev/null || true
fi

echo "SAĞLIK: https://epin.kodvadisi.com.tr/ HTTP kontrolü yapılıyor."
HTTP_CODE="$(curl --silent --show-error --output /dev/null --write-out '%{http_code}' --max-time 30 https://epin.kodvadisi.com.tr/)"
case "$HTTP_CODE" in
    200|301|302) ;;
    *) echo "HTTP sağlık kontrolü başarısız: HTTP $HTTP_CODE"; exit 1 ;;
esac

echo "BAŞARILI: $COMMIT | $(date -Is) | Dağıtım tamamlandı | HTTP sağlık kontrolü: HTTP $HTTP_CODE"
