#!/usr/bin/env bash
# Acceptance test for the Composer distribution: installs the COMMITTED state of this repository into
# empty consumer projects and checks what a consumer actually receives.
#
#   implementations/php/tests/package/consumer-install.sh [commit]      (default: HEAD)
#   COMPOSER_BIN="php /path/composer.phar" ...                          (default: composer)
#
# Everything happens in a temporary directory: branches and tags are created only in a temporary clone.
# Because of that, GitHub itself (authentication, the zip it serves) is NOT covered: see the design ADR, section 8.
# No network: Packagist is disabled and HTTP(S) is pointed at a closed local port, so any lookup would fail.
set -euo pipefail

root=$(cd "$(dirname "${BASH_SOURCE[0]}")/../../../.." && pwd)
here=$root/implementations/php/tests/package
sha=$(git -C "$root" rev-parse --verify "${1:-HEAD}^{commit}")
read -ra composer <<< "${COMPOSER_BIN:-composer}"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

export COMPOSER_HOME=$work/home COMPOSER_CACHE_DIR=$work/cache COMPOSER_NO_INTERACTION=1
export http_proxy=http://127.0.0.1:9 https_proxy=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 HTTPS_PROXY=http://127.0.0.1:9
export COMPOSER_ALLOW_SUPERUSER=1
passed=0
ok() { passed=$((passed + 1)); echo "PASS $1"; }
die() { echo "FAIL $1" >&2; [[ -f $work/log ]] && cat "$work/log" >&2; exit 1; }
run() { "${composer[@]}" "$@" > "$work/log" 2>&1; }

# In a throwaway clone: the commit on main with a hypothetical first tag, then one later empty commit, so that
# "the tag", "the branch tip" and "a pinned older commit" are distinguishable.
repo=$work/repo.git
git clone -q --bare "$root" "$repo"
git -C "$repo" for-each-ref --format='delete %(refname)' | git -C "$repo" update-ref --stdin
tip=$(git -C "$repo" -c user.name=test -c user.email=test@example.invalid commit-tree -p "$sha" -m "later commit" "$sha^{tree}")
git -C "$repo" update-ref refs/heads/main "$tip"
git -C "$repo" symbolic-ref HEAD refs/heads/main
git -C "$repo" update-ref refs/tags/v0.1.0 "$sha"
dist=$work/dist
mkdir "$dist"
git -C "$repo" archive "$sha" | tar -x -C "$dist"
vectors=$(php -r '$n = 0; foreach (glob($argv[1] . "/conformance/vectors/*.json") as $f) { $n += count(json_decode(file_get_contents($f), true)["cases"]); } echo $n;' "$dist")

# consumer <dir> <repository-json> <constraint> [platform-json]
consumer() {
  mkdir "$1"
  php -r '
    [, $dir, $repo, $constraint, $platform] = $argv;
    $config = $platform === "" ? new stdClass() : ["platform" => json_decode($platform, true, 8, JSON_THROW_ON_ERROR)];
    file_put_contents("$dir/composer.json", json_encode([
      "repositories" => [json_decode($repo), ["packagist.org" => false]],
      "require" => ["period/calendar-core" => $constraint], "config" => $config]));
  ' "$1" "$2" "$3" "${4:-}"
}
git_repo='{"type":"git","url":"'$repo'"}'
dist_repo='{"type":"path","url":"'$dist'","options":{"symlink":false,"versions":{"period/calendar-core":"0.1.0"}}}'

run validate --strict --no-check-publish "$dist/composer.json" || die "composer validate --strict"
ok "composer.json is valid (--strict)"

# Constraint -> consumer, with the version and commit that must be locked. The first three use git (source),
# the last the distribution archive contents.
while IFS='|' read -r label repository constraint version reference; do
  c=$work/consumer-$label
  consumer "$c" "$repository" "$constraint"
  run install --no-dev --classmap-authoritative --working-dir "$c" || die "$label: composer install ($constraint)"
  lock=$(php -r '$l = json_decode(file_get_contents($argv[1]), true); $p = $l["packages"][0]; echo count($l["packages"]), " ", $p["version"], " ", $p["source"]["reference"] ?? "-";' "$c/composer.lock")
  expected="1 $version $reference"
  [[ $lock == "$expected" ]] || die "$label: lock has '$lock', expected '$expected'"
  # Run from the consumer directory with a copy of the checker, so nothing resolves back to this repository.
  cp "$here/check.php" "$c/check.php"
  (cd "$c" && php check.php . "$vectors") > "$work/out" 2>&1 || { cat "$work/out" >&2; die "$label: conformance"; }
  ok "$label ($constraint): locked $version, no other packages, $(cat "$work/out")"
done <<LIST
tag|$git_repo|^0.1|v0.1.0|$sha
branch|$git_repo|0.1.x-dev|dev-main|$tip
commit|$git_repo|dev-main#$sha|dev-main|$sha
archive|$dist_repo|^0.1|0.1.0|-
LIST

# The process entry point, through Composer's vendor/bin proxy: exit 0 / 1 / 2 as documented.
c=$work/consumer-archive
bin=$c/vendor/bin/calendar-core
request='{"contract":"calendar-core-io/0.1","operation":"zone.at","input":{"instant":"2026-07-01T00:00:00Z","zone":"%s"}}'
status() { local rc=0; "$bin" > "$work/out" 2>&1 || rc=$?; echo "$rc"; }
[[ $(printf "$request" Asia/Tokyo | status) == 0 ]] && grep -q '"local": "2026-07-01T09:00:00"' "$work/out" || die "bin: success envelope"
[[ $(printf "$request" No/Zone | status) == 1 ]] && grep -q '"unknown_zone"' "$work/out" || die "bin: error envelope"
[[ $(printf 'x' | status) == 2 ]] || die "bin: malformed JSON"
ok "vendor/bin/calendar-core exits 0 / 1 / 2"

# Archive contents: canonical layers are byte-identical to the commit, operations records are absent.
p=$c/vendor/period/calendar-core
git clone -q "$repo" "$work/tree"
for d in docs/spec conformance implementations examples; do
  diff -r "$work/tree/$d" "$p/$d" > "$work/log" || die "archive: $d differs from the commit"
done
ok "archive ships spec, vectors, implementation and examples unchanged"

# Allowlist, so that a new top-level entry or docs/ section fails here until someone decides whether to ship it.
allowed='README.md
composer.json
conformance
conformance/vectors
docs
docs/spec
examples
examples/booking-cli
implementations
implementations/php'
shipped=$(cd "$p" && find . -mindepth 1 -maxdepth 2 | sed 's|^\./||' | LC_ALL=C sort)
diff <(echo "$allowed") <(echo "$shipped") > "$work/log" || die "archive: contents differ from the allowlist (> = not allowed, < = missing)"
ok "archive contains only allowlisted entries"

# Relative links in shipped Markdown must resolve inside the package.
php -r '
  $root = $argv[1]; $n = 0; $broken = [];
  foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() !== "md") { continue; }
    preg_match_all("/\]\(([^)\s]+)\)/", file_get_contents((string) $f), $m);
    foreach ($m[1] as $link) {
      $path = explode("#", $link)[0];
      if ($path === "" || preg_match("/^[a-z]+:/i", $path)) { continue; }
      $n++;
      if (!file_exists($f->getPath() . "/" . $path)) { $broken[] = substr((string) $f, strlen($root) + 1) . " -> $link"; }
    }
  }
  echo implode("\n", $broken ?: ["$n relative links resolve"]), "\n";
  exit($broken || $n === 0 ? 1 : 0);
' "$p" > "$work/log" || die "archive: broken links in shipped Markdown"
ok "archive documentation: $(cat "$work/log")"
php "$p/implementations/php/tests/run.php" > "$work/out" 2>&1 || { cat "$work/out" >&2; die "archive: full test suite"; }
ok "full suite from the installed package: $(tail -1 "$work/out")"

# Unsupported platforms are refused at install time, not at run time. Each case breaks one requirement only.
while IFS='|' read -r label platform reason; do
  c=$work/consumer-$label
  consumer "$c" "$git_repo" '^0.1' "$platform"
  if run install --working-dir "$c"; then die "$label must be refused"; fi
  grep -qF "requires $reason " "$work/log" || die "$label refused for another reason than '$reason'"
  ok "$label is refused (requires $reason)"
done <<'LIST'
php-8.0|{"php":"8.0.30","php-64bit":"8.3.0"}|php ^8.1
php-9.0|{"php":"9.0.0","php-64bit":"8.3.0"}|php ^8.1
php-32bit|{"php":"8.3.0","php-64bit":false}|php-64bit ^8.1
LIST

echo "package: $passed passed, 0 failed (commit $sha, $("${composer[@]}" --version 2>/dev/null | head -1))"
