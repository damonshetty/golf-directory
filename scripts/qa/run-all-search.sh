#!/usr/bin/env bash
# 0.3.25: run every search test set + the town sweep in the documented order, output into $1 (a directory).
# Loads the (TEST) fixtures into golf_dir and deletes them again at the end (search-test-courses.php delete).
# Compare two runs with: python3 scripts/qa/compare-runs.py old_dir new_dir
set -u
OUT=${1:-/workspace/golf/qa-runs/run-$(date +%Y%m%d-%H%M)}; mkdir -p "$OUT"
R=$(cd "$(dirname "$0")/../.." && pwd); Q=$R/scripts/qa; B=${BASE:-http://localhost:8083}
WP="sudo -u www-data HOME=/tmp wp --path=/var/www/golf"
$WP eval-file $Q/search-test-courses.php > "$OUT/load-courses.txt" 2>&1
for s in golf-full carp-parity golf-012 golf golf-020 golf-021; do python3 $Q/search-test.py $Q/search-tests-$s.csv --base $B --out "$OUT/$s.csv" > "$OUT/$s.txt" 2>&1; done
$WP eval-file $Q/search-test-courses.php islands >> "$OUT/load-courses.txt" 2>&1
$WP eval-file $Q/search-test-venues.php > "$OUT/load-venues.txt" 2>&1
$WP eval-file $Q/guides-test.php > "$OUT/load-guides.txt" 2>&1
for f in $Q/search-tests-*.csv; do s=$(basename $f .csv); s=${s#search-tests-}
  case $s in golf-full|carp-parity|golf-012|golf|golf-020|golf-021|example) continue;; esac
  python3 $Q/search-test.py $f --base $B --out "$OUT/$s.csv" > "$OUT/$s.txt" 2>&1; done
$WP eval-file $Q/guides-test.php delete >> "$OUT/load-guides.txt" 2>&1
$WP eval-file $Q/search-test-courses.php delete >> "$OUT/load-courses.txt" 2>&1
python3 $Q/town-sweep.py $Q/town-sweep-names.txt --base $B --out "$OUT/town-sweep.csv" --workers 4 > "$OUT/town-sweep.txt" 2>&1
for f in "$OUT"/*.txt; do echo "$(basename $f): $(grep -E '^[0-9]+/[0-9]+ passed' $f | tail -n 1)"; done
