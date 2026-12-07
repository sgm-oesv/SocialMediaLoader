#!/usr/bin/env bash
# LinkedIn: Authorization-Code -> Access-Token tauschen (und Authorize-URL ausgeben).
#
# Vorgehen:
#   1) Env setzen:  export LI_CLIENT_ID=... LI_CLIENT_SECRET=... LI_REDIRECT_URI=https://DEINE-SUBDOMAIN/linkedin-callback
#   2) ./scripts/linkedin-token.sh url      -> Authorize-URL ausgeben, im Browser öffnen (als Page-Admin einloggen!),
#                                               nach Zustimmung den "code" aus der Redirect-URL kopieren
#   3) export LI_CODE=... ; ./scripts/linkedin-token.sh token
#   4) access_token in SocialMediaLoader eintragen (Admin -> Einstellungen -> LinkedIn)
#      (Token läuft nach 60 Tagen ab -> dann Schritte 2-3 wiederholen)
set -euo pipefail
CMD="${1:-}"
urlencode() { python3 -c 'import sys,urllib.parse;print(urllib.parse.quote(sys.argv[1],safe=""))' "$1"; }

case "$CMD" in
  url)
    : "${LI_CLIENT_ID:?LI_CLIENT_ID fehlt}" "${LI_REDIRECT_URI:?LI_REDIRECT_URI fehlt}"
    echo "Diese URL im Browser öffnen (als Admin der LinkedIn-Seite eingeloggt):"
    echo
    echo "https://www.linkedin.com/oauth/v2/authorization?response_type=code&client_id=${LI_CLIENT_ID}&redirect_uri=$(urlencode "$LI_REDIRECT_URI")&scope=r_organization_social&state=smf"
    echo
    echo "Nach der Zustimmung landest du auf: ${LI_REDIRECT_URI}?code=XXXX&state=smf  -> XXXX kopieren und als LI_CODE exportieren"
    ;;
  token)
    : "${LI_CLIENT_ID:?LI_CLIENT_ID fehlt}" "${LI_CLIENT_SECRET:?LI_CLIENT_SECRET fehlt}" "${LI_REDIRECT_URI:?LI_REDIRECT_URI fehlt}" "${LI_CODE:?LI_CODE fehlt}"
    curl -sS -X POST https://www.linkedin.com/oauth/v2/accessToken \
      -H 'Content-Type: application/x-www-form-urlencoded' \
      --data-urlencode grant_type=authorization_code \
      --data-urlencode code="$LI_CODE" \
      --data-urlencode redirect_uri="$LI_REDIRECT_URI" \
      --data-urlencode client_id="$LI_CLIENT_ID" \
      --data-urlencode client_secret="$LI_CLIENT_SECRET" | tee /tmp/li-token.json
    echo
    echo "access_token: $(grep -o '"access_token":"[^"]*"' /tmp/li-token.json | cut -d'"' -f4)"
    ;;
  *)
    sed -n '2,14p' "$0"; exit 2 ;;
esac
