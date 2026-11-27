#!/bin/sh
# Copy Ask Golf Assist (and visitor stats) mu-plugins onto the local test stack. No secrets.
S=${GOLF_STACK:-/workspace/golf/stack}
R=$(cd "$(dirname "$0")/../.." && pwd)
DEST=$S/www/wp-content/mu-plugins
if [ ! -d "$DEST" ]; then
  echo "Local stack mu-plugins dir not found: $DEST" >&2
  exit 1
fi
cp -a "$R/mu-plugins/ukgm-stats.php" "$DEST/"
cp -a "$R/mu-plugins/ukgm-golf-assist.php" "$DEST/"
rm -rf "$DEST/ukgm-golf-assist"
cp -a "$R/mu-plugins/ukgm-golf-assist" "$DEST/"
if [ -x "$S/wp" ]; then
  "$S/wp" cache flush >/dev/null
fi
echo "mu-plugins synced to $DEST"
