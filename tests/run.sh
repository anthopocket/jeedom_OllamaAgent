#!/bin/bash
# Lance les tests hors Jeedom : faux cœur Jeedom dans un dossier temporaire, plugin relié dedans.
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
echo "Énergie"
JT_ROOT="$ROOT" php "$HERE/tests/test_energy.php" || rc=1
PORT=$((20000 + RANDOM % 20000))
python3 "$HERE/tests/mock_frigate_ollama.py" $PORT "$ROOT/verdict" "$ROOT/mock.log" & MOCK=$!
sleep 1
echo "Règles d'énergie"
JT_ROOT="$ROOT" MOCK_PORT=$PORT php "$HERE/tests/test_rules.php" || rc=1
echo "Apprentissage"
JT_ROOT="$ROOT" php "$HERE/tests/test_learn.php" || rc=1
echo "Maison : PAC, majordome"
JT_ROOT="$ROOT" php "$HERE/tests/test_home.php" || rc=1
echo "Intrusion (faux Frigate + faux Ollama)"
JT_ROOT="$ROOT" MOCK_PORT=$PORT VERDICT_FILE="$ROOT/verdict" ARMED_FILE="$ROOT/armed" MOCK_LOG="$ROOT/mock.log" php "$HERE/tests/test_intrusion.php" || rc=1
kill $MOCK 2>/dev/null
rm -rf "$ROOT"
exit $rc
