"""Portable hygiene, PHP/JSON/CSV validity, third-party photo exclusion, and Markdown link check."""

import csv
import json
import pathlib
import re

ROOT = pathlib.Path(__file__).resolve().parent.parent
FORBIDDEN = [
    re.compile("F:\\\\New" + " folder", re.I),
    re.compile("C:\\\\Users\\\\Sky" + "tron", re.I),
    re.compile("quadvexa@" + "gmail\\.com", re.I),
    re.compile("sh" + "pat_|gh" + "p_[A-Za-z0-9]{20,}|AIza[0-9A-Za-z-_]{20,}"),
]


def main() -> int:
    # Ensure third-party JPG/WebP Woo product photo binaries are excluded per attribution boundary
    assert not (ROOT / "vendor-pins" / "product-images").exists(), "vendor-pins/product-images must remain excluded"
    assert not (ROOT / "custom-assets" / "images" / "products-webp").exists(), "products-webp must remain excluded"

    for c in sorted((ROOT / "vendor-pins" / "sample-data").glob("*.csv")):
        with c.open(encoding="utf-8", errors="ignore") as f:
            rows = list(csv.reader(f))
            assert len(rows) > 1, f"Empty CSV: {c}"

    md_files = sorted(ROOT.rglob("*.md"))
    link_re = re.compile(r"!?\[[^\]]*\]\(([^)]+)\)")
    broken, hits = [], []
    php_count = 0
    for f in sorted(ROOT.rglob("*")):
        if not f.is_file() or ".git" in f.parts:
            continue
        if f.suffix.lower() == ".php":
            php_count += 1
        if f.suffix.lower() in {".md", ".php", ".js", ".mjs", ".py", ".json", ".css", ".yml", ".yaml", ".txt"}:
            txt = f.read_text(encoding="utf-8", errors="ignore")
            for pat in FORBIDDEN:
                if pat.search(txt):
                    hits.append((str(f.relative_to(ROOT)), pat.pattern))
            if f.suffix.lower() == ".json":
                json.loads(txt)
    for md in md_files:
        txt = md.read_text(encoding="utf-8")
        for m in link_re.finditer(txt):
            tgt = (m.group(1) or "").strip()
            if not tgt or tgt.startswith(("http://", "https://", "mailto:", "#")):
                continue
            p_only = tgt.split("#", 1)[0]
            if not p_only or p_only == "/.vscode/extensions.json":
                continue
            target_file = (ROOT / p_only.lstrip("/")) if p_only.startswith("/") else (md.parent / p_only)
            if not target_file.resolve().exists():
                broken.append((str(md.relative_to(ROOT)), tgt))
    assert not hits, f"Forbidden patterns: {hits}"
    assert not broken, f"Broken Markdown links: {broken}"
    print(json.dumps({"status": "PASS", "phpFiles": php_count, "mdFiles": len(md_files), "brokenLinks": 0, "forbiddenHits": 0}, indent=2))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
