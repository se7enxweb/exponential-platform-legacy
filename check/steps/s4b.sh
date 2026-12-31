to=../added-by-the-update/$(date +%Y%m%d-%H%M%S)
git ls-files -z --others --exclude-standard -- $new | while IFS= read -r -d '' f; do
    mkdir -p "$to/$(dirname "$f")" && mv "$f" "$to/$f"
done
