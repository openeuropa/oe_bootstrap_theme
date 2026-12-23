#!/bin/sh
# Checks that the Git LFS files in a directory are pointers.
#
# Usage: check-lfs.sh <directory>
#
# The script takes the files on disk in the directory and its subdirectories. A file is
# an LFS file when the Git attributes set "filter=lfs" for it. The script lists the LFS
# files that are not pointers and exits with 1. It also exits with 1 when the repository
# has no LFS rule, or when the directory has files and none is under the rule. A directory
# without files passes.
set -euf

POINTER_HEADER="version https://git-lfs.github.com/spec/v1"

directory="${1:-}"
if [ -z "$directory" ]; then
  echo "Usage: check-lfs.sh <directory>" >&2
  exit 2
fi
if [ ! -d "$directory" ]; then
  echo "The directory does not exist: $directory" >&2
  exit 2
fi
if ! git -C "$directory" rev-parse --is-inside-work-tree > /dev/null 2>&1; then
  echo "The directory is not in a Git repository: $directory" >&2
  exit 2
fi

# The repository must have an LFS rule, in a .gitattributes file or in .git/info/attributes.
top="$(git -C "$directory" rev-parse --show-toplevel)"
info="$(git -C "$directory" rev-parse --absolute-git-dir)/info/attributes"
# A .gitattributes file in the directory can have the rule too. "find" exits with 0 when it
# finds no file, so the check uses the names that "grep -l" prints.
nested="$(find "$directory" -name .gitattributes -exec grep -ls "filter=lfs" {} +)"
if ! grep -qs "filter=lfs" "$top/.gitattributes" "$info" && [ -z "$nested" ]; then
  echo "The repository has no Git LFS rule (filter=lfs) in .gitattributes." >&2
  exit 1
fi

files="$(find "$directory" -type f)"
if [ -z "$files" ]; then
  exit 0
fi

# "git check-attr" prints "<path>: filter: <value>" for each path. Keep the paths with the
# value "lfs". It works for files that Git does not track.
covered="$(echo "$files" | git check-attr --stdin filter | sed -n 's/: filter: lfs$//p')"
if [ -z "$covered" ]; then
  echo "The directory is not under the Git LFS rule: $directory" >&2
  echo "Check the rule in .gitattributes." >&2
  exit 1
fi

raw="$(
  echo "$covered" | while IFS= read -r file; do
    # tr removes the null bytes of a binary file, which the shell cannot store.
    header="$(head -c "${#POINTER_HEADER}" "$file" | tr -d '\0')"
    if [ "$header" != "$POINTER_HEADER" ]; then
      echo "$file"
    fi
  done
)"
if [ -n "$raw" ]; then
  {
    echo "These files are not Git LFS pointers:"
    echo "$raw" | sed 's/^/  /'
  } >&2
  exit 1
fi
