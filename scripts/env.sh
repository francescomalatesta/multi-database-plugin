# Shared settings for the development scripts. Source it, do not run it.
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
VITO_DIR="${VITO_DIR:-$ROOT/.vito}"
VITO_REPO="${VITO_REPO:-https://github.com/vitodeploy/vito.git}"
# Vito release the plugin is tested against (4.3.0-beta-3), the oldest it supports.
VITO_REF="${VITO_REF:-41f793316d25d9e1f3b48d541e7035b73dde3d1c}"
PLUGIN_REL="app/Vito/Plugins/Francescomalatesta/MultiDatabasePlugin"
PLUGIN_DIR="$VITO_DIR/$PLUGIN_REL"
# Files that make up the plugin, copied into the Vito checkout before every run.
PLUGIN_SOURCES=(Plugin.php Actions Engines Operations Http Mcp Support views tests)
# Prefix that runs a command with PHP 8.4 inside the Vito checkout. Empty means the local PHP.
# Example: PHP_RUN="docker run --rm -v $VITO_DIR:/app -w /app php:8.4-cli"
PHP_RUN="${PHP_RUN:-}"

require_php84() {
  if [ -z "$PHP_RUN" ] && ! php -r 'exit(PHP_VERSION_ID >= 80400 ? 0 : 1);'; then
    echo "Vito needs PHP 8.4, found $(php -r 'echo PHP_VERSION;'). Set PHP_RUN to a PHP 8.4 runner (see scripts/env.sh)." >&2
    exit 1
  fi
}
