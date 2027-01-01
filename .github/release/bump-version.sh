#!/usr/bin/env bash
# Compute the next plugin release from commits since the latest vX.Y.Z tag,
# then update version.php and prepend a CHANGES.md section.
#
# Bump type:
#   feat!: or feat(scope)!:  -> major
#   feat:  or feat(scope):   -> minor
#   anything else            -> patch
#
# $plugin->version is YYYYMMDDNN and is always greater than the current value.
# $plugin->release is the new semver without the leading v.
#
# Usage:
#   bash .github/release/bump-version.sh           # write the files
#   bash .github/release/bump-version.sh --dry-run # print the plan only
#
# Optional environment:
#   BUMP_TODAY=YYYYMMDD   override the UTC date used for the build number
#   GITHUB_OUTPUT         when set, write new_tag, release, build, skipped

set -euo pipefail

repo_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$repo_root"

dry_run=0
if [[ "${1:-}" == "--dry-run" ]]; then
  dry_run=1
elif [[ -n "${1:-}" ]]; then
  echo "Usage: $0 [--dry-run]" >&2
  exit 1
fi

fail() {
  echo "::error::$*" >&2
  echo "$*" >&2
  exit 1
}

write_output() {
  local key="$1"
  local value="$2"
  if [[ -n "${GITHUB_OUTPUT:-}" ]]; then
    echo "${key}=${value}" >> "$GITHUB_OUTPUT"
  fi
}

latest_tag="$(git tag -l --sort=-v:refname | awk '/^v[0-9]+\.[0-9]+\.[0-9]+$/ { print; exit }')"
if [[ -z "$latest_tag" ]]; then
  fail "No vX.Y.Z tag found. Tag the current release before enabling automatic bumps."
fi

if ! git rev-parse --verify --quiet "${latest_tag}^{commit}" >/dev/null; then
  fail "Tag ${latest_tag} does not point at a commit."
fi

echo "Latest tag: ${latest_tag}"

mapfile -t subjects < <(git log "${latest_tag}..HEAD" --format='%s')
if [[ "${#subjects[@]}" -eq 0 ]]; then
  echo "No commits since ${latest_tag}; skipping bump."
  write_output skipped true
  exit 0
fi

echo "Commits since ${latest_tag}:"
git log "${latest_tag}..HEAD" --oneline

bump="patch"
major_re='^feat(\([^)]+\))?!:'
minor_re='^feat(\([^)]+\))?:'
for subject in "${subjects[@]}"; do
  if [[ "$subject" =~ $major_re ]]; then
    bump="major"
    break
  fi
done
if [[ "$bump" != "major" ]]; then
  for subject in "${subjects[@]}"; do
    if [[ "$subject" =~ $minor_re ]]; then
      bump="minor"
      break
    fi
  done
fi

version="${latest_tag#v}"
IFS=. read -r major minor patch <<< "$version"
if [[ ! "$major" =~ ^[0-9]+$ || ! "$minor" =~ ^[0-9]+$ || ! "$patch" =~ ^[0-9]+$ ]]; then
  fail "Latest tag ${latest_tag} is not a three-part version."
fi

case "$bump" in
  major)
    major=$((major + 1))
    minor=0
    patch=0
    ;;
  minor)
    minor=$((minor + 1))
    patch=0
    ;;
  *)
    patch=$((patch + 1))
    ;;
esac

new_tag="v${major}.${minor}.${patch}"
release="${new_tag#v}"
echo "Bump type: ${bump}"
echo "New tag: ${new_tag}"

if git rev-parse --verify --quiet "refs/tags/${new_tag}" >/dev/null; then
  fail "Tag ${new_tag} already exists."
fi

current_build="$(python3 - <<'PY'
import re
from pathlib import Path
text = Path("version.php").read_text(encoding="utf-8")
match = re.search(r"^\s*\$plugin->version\s*=\s*([0-9]+)\s*;", text, re.MULTILINE)
if not match:
    raise SystemExit("version.php has no numeric $plugin->version")
print(match.group(1))
PY
)"

if [[ ! "$current_build" =~ ^[0-9]{10}$ ]]; then
  fail "\$plugin->version ${current_build} is not a 10-digit YYYYMMDDNN value."
fi

today="${BUMP_TODAY:-$(date -u +%Y%m%d)}"
if [[ ! "$today" =~ ^[0-9]{8}$ ]]; then
  fail "Build date ${today} is not YYYYMMDD."
fi

current_date="${current_build:0:8}"
current_nn="${current_build:8:2}"

if [[ "$today" > "$current_date" ]]; then
  build="${today}01"
elif [[ "$today" == "$current_date" ]]; then
  next_nn=$((10#$current_nn + 1))
  if (( next_nn > 99 )); then
    fail "\$plugin->version ${current_build} cannot be incremented further today."
  fi
  build="${today}$(printf '%02d' "$next_nn")"
else
  # Clock or a previously set future build: keep the number moving forward.
  build="$((10#$current_build + 1))"
  if [[ ! "$build" =~ ^[0-9]{10}$ ]]; then
    fail "Incremented \$plugin->version ${build} is not a 10-digit value."
  fi
fi

if (( 10#$build <= 10#$current_build )); then
  fail "New \$plugin->version ${build} is not greater than ${current_build}."
fi

echo "Current build: ${current_build}"
echo "New build: ${build}"
echo "Release: ${release}"

changelog_file="$(mktemp)"
trap 'rm -f "$changelog_file"' EXIT
python3 - "$new_tag" "$latest_tag" "$changelog_file" <<'PY'
import re
import subprocess
import sys
from pathlib import Path

new_tag, latest_tag, destination = sys.argv[1], sys.argv[2], sys.argv[3]
subjects = subprocess.check_output(
    ["git", "log", f"{latest_tag}..HEAD", "--format=%s"],
    text=True,
).splitlines()

prefix = re.compile(
    r"^(feat|fix|chore|docs|style|refactor|perf|test|build|ci|revert)"
    r"(\([^)]+\))?!?:\s*",
    re.IGNORECASE,
)
skip = re.compile(r"^(\[skip ci\]|chore: bump version|Merge )", re.IGNORECASE)
pr_suffix = re.compile(r"\s+\(#\d+\)$")

items = []
seen = set()
for subject in subjects:
    subject = subject.strip()
    if not subject or skip.match(subject):
        continue
    cleaned = prefix.sub("", subject)
    cleaned = pr_suffix.sub("", cleaned).strip()
    if not cleaned or cleaned in seen:
        continue
    seen.add(cleaned)
    items.append(cleaned)

if not items:
    items.append(f"Release {new_tag[1:]}.")

lines = [f"## {new_tag}", ""]
lines.extend(f"- {item}" for item in items)
lines.append("")
Path(destination).write_text("\n".join(lines) + "\n", encoding="utf-8")
PY

echo "CHANGES.md entry:"
cat "$changelog_file"

write_output new_tag "$new_tag"
write_output release "$release"
write_output build "$build"
write_output bump "$bump"
write_output skipped false

if (( dry_run )); then
  echo "Dry run: version.php and CHANGES.md were not modified."
  exit 0
fi

python3 - "$build" "$release" <<'PY'
import re
import sys
from pathlib import Path

build, release = sys.argv[1], sys.argv[2]
path = Path("version.php")
text = path.read_text(encoding="utf-8")
text, n_version = re.subn(
    r"^(\s*\$plugin->version\s*=\s*)[0-9]+(\s*;)",
    rf"\g<1>{build}\2",
    text,
    count=1,
    flags=re.MULTILINE,
)
text, n_release = re.subn(
    r"^(\s*\$plugin->release\s*=\s*)'[^']*'(\s*;)",
    rf"\g<1>'{release}'\2",
    text,
    count=1,
    flags=re.MULTILINE,
)
if n_version != 1 or n_release != 1:
    raise SystemExit("Could not update $plugin->version and $plugin->release in version.php")
path.write_text(text, encoding="utf-8")
PY

python3 - "$changelog_file" <<'PY'
import sys
from pathlib import Path

entry = Path(sys.argv[1]).read_text(encoding="utf-8")
if not entry.endswith("\n"):
    entry += "\n"
path = Path("CHANGES.md")
text = path.read_text(encoding="utf-8")
lines = text.splitlines(keepends=True)
if not lines:
    raise SystemExit("CHANGES.md is empty")

# Keep the existing "# Changes" title, then insert the new section.
if lines[0].startswith("# "):
    head = [lines[0]]
    rest = lines[1:]
    while rest and rest[0].strip() == "":
        rest = rest[1:]
    new_text = "".join(head) + "\n" + entry + "".join(rest)
else:
    new_text = entry + "\n" + text
path.write_text(new_text, encoding="utf-8")
PY

echo "Updated version.php:"
# The dollar signs are literal PHP source, not shell expansions.
# shellcheck disable=SC2016
grep -E '\$plugin->(version|release)' version.php
echo "Updated CHANGES.md head:"
head -n 20 CHANGES.md
