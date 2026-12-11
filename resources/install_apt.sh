#!/bin/bash
# Installation de Claude Code (utilisé par les agents réglés sur Claude).
# Installé dans le dossier du plugin, pour l'utilisateur www-data : rien n'est mis dans le système.
PROGRESS_FILE=${1:-/tmp/jeedom/ollamaAgent/dependance}
mkdir -p "$(dirname "$PROGRESS_FILE")"
touch "$PROGRESS_FILE"
echo 0 > "$PROGRESS_FILE"

BASE="$(cd "$(dirname "$0")/.." && pwd)/data/claude"
HOME_DIR="$BASE/home"
echo "*** Installation de Claude Code dans $HOME_DIR ***"
mkdir -p "$HOME_DIR" "$BASE/work"
echo 10 > "$PROGRESS_FILE"

if ! command -v curl >/dev/null 2>&1; then
    apt-get update && apt-get install -y curl
fi
echo 20 > "$PROGRESS_FILE"

# installateur officiel (programme autonome, sans Node.js)
export HOME="$HOME_DIR"
curl -fsSL https://claude.ai/install.sh -o "$BASE/install.sh" && bash "$BASE/install.sh"
RC=$?
rm -f "$BASE/install.sh"
echo 80 > "$PROGRESS_FILE"

chown -R www-data:www-data "$BASE"
chmod -R u+rwX "$BASE"

if [ $RC -ne 0 ] || [ ! -x "$HOME_DIR/.local/bin/claude" ]; then
    echo "*** ERREUR : Claude Code n'a pas pu être installé ***"
    echo 100 > "$PROGRESS_FILE"
    rm -f "$PROGRESS_FILE"
    exit 1
fi
sudo -u www-data HOME="$HOME_DIR" DISABLE_AUTOUPDATER=1 "$HOME_DIR/.local/bin/claude" --version
echo 100 > "$PROGRESS_FILE"
echo "*** Claude Code installé ***"
rm -f "$PROGRESS_FILE"
