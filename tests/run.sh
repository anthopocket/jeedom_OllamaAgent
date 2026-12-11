#!/bin/bash
# Lance les tests hors Jeedom : faux cœur Jeedom dans un dossier temporaire, plugin relié dedans.
set -e
HERE="$(cd "$(dirname "$0")/.." && pwd)"
ROOT="$(mktemp -d)"
mkdir -p "$ROOT/core/php" "$ROOT/plugins"
cp "$HERE/tests/jeedom_stub.php" "$ROOT/core/php/core.inc.php"
mkdir -p "$ROOT/plugins/ollamaAgent" && (cd "$HERE" && tar --exclude=.git --exclude=data -cf - .) | (cd "$ROOT/plugins/ollamaAgent" && tar -xf -)
echo "Syntaxe PHP"
for f in $(find "$HERE/core" "$HERE/plugin_info" "$HERE/desktop/php" -name '*.php'); do php -l "$f" >/dev/null || exit 1; done
echo "  ok"
JT_ROOT="$ROOT" php "$HERE/tests/tests.php"
rc=$?
rm -rf "$ROOT"
exit $rc
