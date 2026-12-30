#!/usr/bin/env python3
"""Build a release: python3 bin/release.py
Writes the zip and update.json into releases/. Commit and push to main to publish."""
import datetime, html, json, pathlib, re, sys, zipfile
root = pathlib.Path(__file__).resolve().parent.parent
slug = "mjs-reviews-feed-for-google"
out = pathlib.Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else root / "releases"
out.mkdir(exist_ok=True)
main, readme = (root / slug / f"{slug}.php").read_text(), (root / slug / "readme.txt").read_text()
ver = re.search(r"^ \* Version:\s+(\S+)", main, re.M)[1]
assert f"'MJGR_VERSION', '{ver}'" in main and f"Stable tag: {ver}" in readme, "version numbers differ"
notes = re.search(rf"^= {re.escape(ver)} =\n(.*?)(?=^= |\Z)", readme, re.M | re.S)[1]
field = lambda name: re.search(rf"^{name}:\s*(\S+)", readme, re.M)[1]
name = f"{slug}-{ver}.zip"
assert not (out / name).exists(), f"{name} is already released: raise the version first"
with zipfile.ZipFile(out / name, "w", zipfile.ZIP_DEFLATED) as z:
    for f in sorted((root / slug).rglob("*")):
        if f.is_file():
            z.write(f, f.relative_to(root))
items = "".join(f"<li>{html.escape(l[2:])}</li>" for l in notes.splitlines() if l.startswith("* "))
(out / "update.json").write_text(json.dumps({
    "version": ver,
    "package": f"https://raw.githubusercontent.com/EmJay4412/EmJay4412-ReviewsFeed-MJStudios/main/releases/{name}",
    "requires": field("Requires at least"), "tested": field("Tested up to"), "requires_php": field("Requires PHP"),
    "date": datetime.date.today().isoformat(), "changelog": f"<h4>{ver}</h4><ul>{items}</ul>",
}, indent=2) + "\n")
if out == root / "releases":
    page = root / "README.md"
    text = re.sub(rf"{slug}-[\d.]+\.zip", name, page.read_text())
    text = re.sub(r"badge/version-[\d.]+-", f"badge/version-{ver}-", text)
    page.write_text(re.sub(r"Version [\d.]+, ready", f"Version {ver}, ready", text))
print("Built", name)
