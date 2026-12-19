#!/usr/bin/env bash
# Run vm_instructions in the given extension worktree. Gungraun embeds the runner path at
# compile time and requires an exact version match, so cache each version under head's target/.
set -euo pipefail

runners=$PWD/target/gungraun-runner
cd "$1"
shift

version=$(sed -n '/^name = "gungraun"$/{n;s/^version = "\(.*\)"$/\1/p;}' Cargo.lock)
if [ -z "$version" ]; then
  echo "bench: no gungraun in $PWD/Cargo.lock" >&2
  exit 1
fi
export GUNGRAUN_RUNNER="$runners/$version/bin/gungraun-runner"
if [ ! -x "$GUNGRAUN_RUNNER" ]; then
  cargo install --locked gungraun-runner --version "$version" --root "$runners/$version"
fi

cargo bench -p restate-php-core --features bench --locked --bench vm_instructions -- --save-summary=json "$@"
