#!/usr/bin/env python3
# Vendored from dead-reckoning-labs/mantis house-rules/check.py at tag house-rules-v1
# (commit 118e7c09697573134115954eb5b9aa70d5aff544). Do not edit here: change it in mantis
# and resync this file and grandfathered.json from the new tag.
"""House rules check (Check A). Stdlib only, Python 3.9+.

Scans the lines a pull request adds (git diff <base>...HEAD) for:
  emdash     U+2014 on added lines (code comments skipped, lone UI placeholders flagged)
  colorbar   thin colored accent stripes on one edge (v2 pattern)
  byhand     forbidden "<verb> ... by hand" copy wording
  migration  rules for migration files added in the PR (grandfathered files exempt)

Usage:
  python3 check.py --base <ref> [--config .house-rules.json] [--mode warn|block]

Warn mode (the default until the blocking date) always exits 0.
Block mode exits 1 when any finding is reported.
"""
import argparse
import fnmatch
import json
import os
import re
import subprocess
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
EMDASH = "\u2014"
RULES = ("emdash", "colorbar", "byhand", "migration")
DEFAULT_BLOCKING_FROM = "2026-12-23"

# ---------------------------------------------------------------- file kinds
EXEMPT_RE = re.compile(
    r"(^|/)(node_modules|dist|build|\.next|vendor|vendored|third_party|third-party|fixtures|__fixtures__"
    r"|__snapshots__|coverage|\.git)/"
    r"|(^|/)(package-lock\.json|bun\.lockb?|pnpm-lock\.yaml|yarn\.lock|LICENSE[^/]*|NOTICE[^/]*|knip-baseline\.json)$"
    r"|\.(min\.js|min\.css|map|snap|lock|svg|png|jpe?g|gif|webp|ico|pdf|woff2?|ttf|otf|mp4|mov|zip|gz)$"
    r"|(^|/)drizzle/meta/|(^|/)migrations/meta/"
    r"|\.generated\.|(^|/)generated/|\.gen\."
)
TEXT_EXT = {".md", ".mdx", ".txt", ".html", ".htm", ".ts", ".tsx", ".js", ".jsx", ".mjs", ".cjs", ".py",
            ".css", ".scss", ".json", ".yml", ".yaml", ".sql", ".swift", ".sh", ".vue", ".svelte", ".astro",
            ".hbs", ".eml", ".toml", ".kt", ".rb", ".go"}
DOC_EXT = {".md", ".mdx", ".txt"}
UI_EXT = {".tsx", ".jsx", ".html", ".htm", ".vue", ".svelte", ".astro", ".swift", ".hbs"}
TEST_RE = re.compile(r"(\.test\.|\.spec\.|(^|/)__tests__/|(^|/)tests?/|(^|/)test_[^/]*\.py$)")
COMMENT_RE = re.compile(r"^\s*(//|/\*|\*|#(?!\w*[{(:])|<!--|--\s|--$|\{\s*/\*)")
CHANGELOG_RE = re.compile(r"(^|/)CHANGELOG[^/]*$", re.I)

# Blocks inside a file that a tool regenerates; em dashes there are exempt.
EXEMPT_BLOCKS = [("<!-- BEGIN:nextjs-agent-rules -->", "<!-- END:nextjs-agent-rules -->")]


def ext_of(path):
    return os.path.splitext(path)[1].lower()


def is_exempt(path, extra_globs=()):
    if EXEMPT_RE.search(path) or ext_of(path) not in TEXT_EXT:
        return True
    return any(fnmatch.fnmatch(path, g) for g in extra_globs)


def is_comment(line):
    return bool(COMMENT_RE.match(line))


# ---------------------------------------------------------------- rule: emdash
PLACEHOLDER_RE = re.compile(r"""[\'"`>{(?:]\s*""" + EMDASH + r"""\s*[\'"`<})]""")


def exempt_block_lines(full_lines):
    """Line numbers (1 based) inside a generated block such as the Next.js AGENTS.md block."""
    out = set()
    inside = False
    for i, line in enumerate(full_lines, 1):
        for begin, end in EXEMPT_BLOCKS:
            if begin in line:
                inside = True
            if end in line:
                out.add(i)
                inside = False
        if inside:
            out.add(i)
    return out


def check_emdash(path, added, full_lines=None):
    findings = []
    skip = exempt_block_lines(full_lines or [])
    is_doc = ext_of(path) in DOC_EXT
    for no, text in added:
        if EMDASH not in text or no in skip:
            continue
        if not is_doc and is_comment(text):
            continue
        if PLACEHOLDER_RE.search(text) and not is_doc:
            msg = "Em dash used as an empty placeholder. Use a plain hyphen, n/a or leave it blank."
        else:
            msg = "Em dash on a new line. Use a comma, colon or period."
        findings.append(("emdash", path, no, msg))
    return findings


# ---------------------------------------------------------------- rule: colorbar (v2)
NEUTRAL = (r"(?:gray|grey|slate|zinc|neutral|stone|white|black|transparent|border|muted|input|divider|line|current"
           r"|inherit|base|surface|card|background|foreground|subtle|default|hairline|rule|separator|outline)")
TW_SIDE = re.compile(r"(?<![\w-])(?:[a-z0-9]+:)*border-([lrtbse]|x|y)(?:-(\d+|\[[^\]]+\]))?(?![\w-])")
TW_COLOR = re.compile(
    r"(?<![\w-])(?:[a-z0-9]+:)*border-(?:[lrtbse]-)?([a-z]+(?:-[a-z]+)*?)(?:-(\d{2,3}))?(?:/\d+)?(?![\w-])"
    r"|(?<![\w-])(?:[a-z0-9]+:)*border-(?:[lrtbse]-)?\[(#[0-9a-fA-F]{3,8}|var\([^\]]+\)|rgb[^\]]+)\]")
TW_NONCOLOR = re.compile(r"^(?:solid|dashed|dotted|double|none|collapse|separate|spacing|opacity|[lrtbsexy]|\d+)$")
CSS_SIDE = re.compile(
    r"border-?(left|right|top|bottom|inline-start|inline-end|Left|Right|Top|Bottom)\s*:\s*['\"`]?\s*(\d+(?:\.\d+)?)px"
    r"\s+(solid|dashed|dotted|double)\s+((?:rgba?\([^)]*\)|[^;'\"`,}])+)", re.I)
SHADOW_INSET = re.compile(
    r"(?:box-?shadow\s*:\s*['\"`]?\s*inset\s+(-?\d+)(?:px)?\s+(-?\d+)(?:px)?\s+0(?:px)?\s+((?:rgba?\([^)]*\)|[^,;'\"`}])+)"
    r"|shadow-\[inset_(-?\d+)px_(-?\d+)(?:px)?_0(?:px)?_([^\]]+)\])", re.I)
PSEUDO_TW = re.compile(r"(before|after):(?:absolute|content)")
PSEUDO_TW_STRIPE = re.compile(r"(before|after):(?:w-(?:0\.5|1|1\.5|2|\[\d+px\])|h-(?:0\.5|1|1\.5|2|\[\d+px\]))")
PSEUDO_TW_BG = re.compile(r"(before|after):bg-(?!" + NEUTRAL + r")")
ALLOW_TAB = "house-rules: allow tab-underline"


def _hex_neutral(h):
    h = h.lstrip("#")
    if len(h) in (3, 4):
        h = "".join(ch * 2 for ch in h[:3])
    try:
        r, g, b = int(h[0:2], 16), int(h[2:4], 16), int(h[4:6], 16)
    except ValueError:
        return False
    mx, mn = max(r, g, b), min(r, g, b)
    return mx == 0 or (mx - mn) / mx < 0.25 or mx < 70


def is_neutral(c):
    c = c.strip().lower().rstrip(")").strip()
    m = re.match(r"#([0-9a-f]{3,8})\b", c)
    if m and _hex_neutral(m.group(1)):
        return True
    m = re.match(r"rgba?\(([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)(?:\s*,\s*([\d.]+))?", c)
    if m:
        r, g, b = (float(x) for x in m.groups()[:3])
        a = float(m.group(4) or 1)
        mx, mn = max(r, g, b), min(r, g, b)
        if a < 0.35 or mx == 0 or (mx - mn) / mx < 0.25:
            return True
    if re.search(r"ink|hairline|line|muted|border|rule|text|fg|divider|gray|grey", c):
        return True
    return bool(re.match(NEUTRAL, c))


def colorbar_line(line):
    hits = []
    sides = list(TW_SIDE.finditer(line))
    if sides:
        colors = []
        for m in TW_COLOR.finditer(line):
            name = m.group(1) or m.group(3) or ""
            if not name or TW_NONCOLOR.match(name):
                continue
            colors.append(name)
        bad = [c for c in colors if not is_neutral(c)]
        for s in sides:
            side, w = s.group(1), s.group(2)
            if side in ("x", "y"):
                continue
            if side in ("t", "b") and (w is None or w in ("0", "1", "[1px]")):
                continue
            if w == "0":
                continue
            if bad:
                hits.append("border-%s%s with %s" % (side, "-" + w if w else "", bad[0]))
                break
    for m in CSS_SIDE.finditer(line):
        side, w, col = m.group(1).lower(), float(m.group(2)), m.group(4)
        if m.group(3).lower() in ("dashed", "dotted"):
            continue
        if w <= 8 and not is_neutral(col) and not (side in ("top", "bottom") and w <= 1):
            hits.append("border-%s %spx %s" % (side, m.group(2), col.strip()[:30]))
    for m in SHADOW_INSET.finditer(line):
        if m.group(1) is not None:
            x, y, col = m.group(1), m.group(2), m.group(3)
        else:
            x, y, col = m.group(4), m.group(5), m.group(6)
        if (x == "0") == (y == "0"):
            continue
        if col.strip().startswith("0") or is_neutral(col):
            continue
        hits.append("inset box-shadow stripe %s %s %s" % (x, y, col.strip()[:25]))
    if PSEUDO_TW.search(line) and PSEUDO_TW_STRIPE.search(line) and PSEUDO_TW_BG.search(line):
        hits.append("pseudo element stripe")
    return hits


def check_colorbar(path, added, full_lines=None):
    if ext_of(path) in DOC_EXT or TEST_RE.search(path):
        return []
    full_lines = full_lines or []
    findings = []
    for no, text in added:
        if is_comment(text) or ALLOW_TAB in text:
            continue
        prev = full_lines[no - 2] if 2 <= no <= len(full_lines) + 1 else ""
        if ALLOW_TAB in prev:
            continue
        for h in colorbar_line(text):
            findings.append(("colorbar", path, no,
                             "Color bar (%s). No colored accent stripes on any edge; put brand color on buttons, "
                             "chips or imagery. Tab underline? Add 'house-rules: allow tab-underline'." % h))
    return findings


# ---------------------------------------------------------------- rule: byhand
BYHAND_RE = re.compile(
    r"\b(log|logs|logged|logging|enter|enters|entered|entering|add|adds|added|adding|record|records|recorded"
    r"|recording|input|inputs|inputted|type|typed|typing|key|keyed|track|tracked|fill|filled|count|counted"
    r"|set|sets|apply|applied|applies|update|updated|edit|edited)\b"
    r"[^\n.;]{0,40}?\bby[ -]hand\b", re.I)


def check_byhand(path, added, full_lines=None):
    if CHANGELOG_RE.search(path):
        return []
    is_doc = ext_of(path) in DOC_EXT
    findings = []
    for no, text in added:
        if not is_doc and is_comment(text):
            continue
        if BYHAND_RE.search(text):
            findings.append(("byhand", path, no,
                             "Forbidden 'by hand' wording. Write 'enter manually' or 'log manually'."))
    return findings


# ---------------------------------------------------------------- rule: migration
ALLOW_DESTRUCTIVE = re.compile(r"house-rules:\s*allow-destructive\s+\S", re.I)
MIG_NAME = re.compile(r"^(\d{3,})_[^/]*\.sql$")
NEEDS_INE = re.compile(
    r"\bCREATE\s+(?:UNIQUE\s+)?(TABLE|INDEX|SEQUENCE|SCHEMA)\s+(?:CONCURRENTLY\s+)?(?!IF\s+NOT\s+EXISTS)", re.I)
ADD_COLUMN = re.compile(r"\bADD\s+COLUMN\s+(?!IF\s+NOT\s+EXISTS)", re.I)
CREATE_TYPE = re.compile(r"\bCREATE\s+TYPE\b", re.I)
DESTRUCTIVE = [
    (re.compile(r"\bDROP\s+TABLE\b", re.I), "DROP TABLE"),
    (re.compile(r"\bDROP\s+COLUMN\b", re.I), "DROP COLUMN"),
    (re.compile(r"\bDROP\s+TYPE\b", re.I), "DROP TYPE"),
    (re.compile(r"\bTRUNCATE\b", re.I), "TRUNCATE"),
    (re.compile(r"\bALTER\s+COLUMN\s+\"?[\w]+\"?\s+(?:SET\s+DATA\s+)?TYPE\b", re.I), "ALTER COLUMN TYPE"),
]
DELETE_FROM = re.compile(r"\bDELETE\s+FROM\b", re.I)


def sql_statements(text):
    """Split SQL into (start_line, statement_text) with comments blanked.

    Dollar quoted bodies (DO $$ ... $$, functions) stay inside one statement.
    Statement breaks are ';' outside quotes and drizzle's '--> statement-breakpoint'.
    """
    out = []
    buf = []
    start = None
    line = 1
    i = 0
    n = len(text)
    dollar = None
    quote = False
    while i < n:
        ch = text[i]
        if dollar is None and not quote:
            if text.startswith("--", i):
                j = text.find("\n", i)
                j = n if j < 0 else j
                if text.startswith("--> statement-breakpoint", i) and buf:
                    out.append((start, "".join(buf)))
                    buf, start = [], None
                buf.append(" " * (j - i))
                i = j
                continue
            m = re.match(r"\$[A-Za-z_]*\$", text[i:i + 40])
            if m:
                dollar = m.group(0)
                if start is None:
                    start = line
                buf.append(dollar)
                i += len(dollar)
                continue
            if ch == "'":
                quote = True
            elif ch == ";":
                buf.append(ch)
                if "".join(buf).strip(" ;\n\t"):
                    out.append((start, "".join(buf)))
                buf, start = [], None
                i += 1
                continue
        elif dollar is not None:
            if text.startswith(dollar, i):
                buf.append(dollar)
                i += len(dollar)
                dollar = None
                continue
        elif quote and ch == "'":
            quote = False
        if ch == "\n":
            line += 1
        elif start is None and not ch.isspace():
            start = line
        buf.append(ch)
        i += 1
    if "".join(buf).strip():
        out.append((start or line, "".join(buf)))
    return out


def _prev_nonblank(lines, idx):
    """Text of the nearest non-blank line above 1-based line idx."""
    j = idx - 2
    while j >= 0:
        if lines[j].strip():
            return lines[j]
        j -= 1
    return ""


def check_migration_sql(path, text):
    findings = []
    lines = text.split("\n")
    for start, stmt in sql_statements(text):
        flat = " ".join(stmt.split())
        if NEEDS_INE.search(stmt):
            findings.append(("migration", path, start, "CREATE without IF NOT EXISTS: " + flat[:90]))
        if ADD_COLUMN.search(stmt):
            findings.append(("migration", path, start, "ADD COLUMN without IF NOT EXISTS: " + flat[:90]))
        if CREATE_TYPE.search(stmt) and not re.search(r"^\s*DO\b", stmt, re.I):
            findings.append(("migration", path, start,
                             "CREATE TYPE must sit in a DO block that catches duplicate_object."))
        in_trigger = bool(re.search(r"\bCREATE\s+(?:OR\s+REPLACE\s+)?(?:CONSTRAINT\s+)?TRIGGER\b", stmt, re.I))
        what = []
        for rx, label in DESTRUCTIVE:
            m = rx.search(stmt)
            if m and not (label == "TRUNCATE" and in_trigger):
                what.append((label, m.start()))
        if DELETE_FROM.search(stmt) and not re.search(r"\bWHERE\b", stmt, re.I):
            what.append(("DELETE without WHERE", DELETE_FROM.search(stmt).start()))
        for label, off in what:
            lead = len(stmt) - len(stmt.lstrip())
            hit_line = start + stmt[:off].count("\n") - stmt[:lead].count("\n")
            above = {_prev_nonblank(lines, start), _prev_nonblank(lines, hit_line)}
            if hit_line <= len(lines):
                above.add(lines[hit_line - 1])
            if any(ALLOW_DESTRUCTIVE.search(a) for a in above):
                continue
            findings.append(("migration", path, hit_line,
                             "%s needs '-- house-rules: allow-destructive <reason>' on the line above." % label))
    return findings


def check_migration_numbers(added_paths, base_numbers, journal=None, base_tags=(), order="journal"):
    """Numbering and journal checks for new migration files in one folder.

    added_paths: new migration file paths (same folder). base_numbers: numbers already on the base
    branch (files plus journal tags). journal: parsed _journal.json at HEAD or None.
    Reports the first break only.
    """
    findings = []
    nums = []
    for p in sorted(added_paths):
        m = MIG_NAME.match(os.path.basename(p))
        if m:
            nums.append((int(m.group(1)), p))
    if not nums:
        return findings
    expect = (max(base_numbers) + 1) if base_numbers else nums[0][0]
    for num, p in nums:
        if num != expect:
            findings.append(("migration", p, 1, "Migration number %04d is not the next free number %04d."
                             % (num, expect)))
            return findings
        expect += 1
    if order != "journal" or journal is None:
        return findings
    entries = journal.get("entries", [])
    tags = [e.get("tag", "") for e in entries]
    for num, p in nums:
        tag = os.path.basename(p)[:-4]
        if tag not in tags:
            findings.append(("migration", p, 1, "Migration %s is not in meta/_journal.json." % tag))
            return findings
    first = min(tags.index(os.path.basename(p)[:-4]) for _, p in nums)
    base_set = set(base_tags)
    prev_when = entries[first - 1].get("when", 0) if first > 0 else 0
    prev_idx = entries[first - 1].get("idx", first - 1) if first > 0 else -1
    for i in range(first, len(entries)):
        e = entries[i]
        problem = None
        # Old gaps before the new entries are grandfathered: idx only has to follow the entry before it.
        if e.get("idx") != prev_idx + 1:
            problem = "journal idx %s follows idx %s" % (e.get("idx"), prev_idx)
        elif e.get("when", 0) <= prev_when:
            problem = "journal 'when' not ascending at %s" % e.get("tag")
        elif e.get("tag") in base_set:
            problem = "new migrations must come after every existing journal entry (%s)" % e.get("tag")
        if problem:
            p = nums[0][1]
            findings.append(("migration", p, 1, "Journal order: " + problem + "."))
            return findings
        prev_when = e.get("when", 0)
        prev_idx = e.get("idx", prev_idx + 1)
    return findings


# ---------------------------------------------------------------- git plumbing
def git(*args):
    r = subprocess.run(["git"] + list(args), stdout=subprocess.PIPE, stderr=subprocess.PIPE)
    if r.returncode != 0:
        raise RuntimeError("git %s failed: %s" % (" ".join(args), r.stderr.decode("utf-8", "replace").strip()))
    return r.stdout.decode("utf-8", "replace")


def parse_diff(diff_text):
    """Map path -> list of (line_no, text) for added lines from a unified=0 diff."""
    out = {}
    path = None
    no = 0
    for raw in diff_text.split("\n"):
        if raw.startswith("+++ "):
            p = raw[4:]
            path = None if p == "/dev/null" else (p[2:] if p.startswith("b/") else p)
            if path is not None:
                out.setdefault(path, [])
            continue
        if raw.startswith("@@"):
            m = re.search(r"\+(\d+)(?:,(\d+))?", raw)
            no = int(m.group(1)) if m else 0
            continue
        if path is None or raw.startswith("---") or raw.startswith("diff ") or raw.startswith("index "):
            continue
        if raw.startswith("+"):
            out[path].append((no, raw[1:]))
            no += 1
    return out


def read_lines(path):
    try:
        with open(path, encoding="utf-8", errors="replace") as f:
            return f.read().split("\n")
    except OSError:
        return []


def load_config(path):
    if path and os.path.exists(path):
        with open(path, encoding="utf-8") as f:
            return json.load(f)
    return {}


def repo_name(cfg):
    if cfg.get("repo"):
        return cfg["repo"]
    gr = os.environ.get("GITHUB_REPOSITORY", "")
    if gr:
        return gr.split("/")[-1]
    try:
        return os.path.basename(git("rev-parse", "--show-toplevel").strip())
    except RuntimeError:
        return ""


def load_grandfathered(repo):
    with open(os.path.join(HERE, "grandfathered.json"), encoding="utf-8") as f:
        return set(json.load(f).get(repo, []))


def run_migrations(cfg, merge_base, added_files, repo):
    findings = []
    mig = cfg.get("migrations") or {}
    dirs = mig.get("dirs", [])
    order = mig.get("order", "journal")
    grand = load_grandfathered(repo)
    for d in dirs:
        d = d.rstrip("/")
        new = [p for p in added_files if os.path.dirname(p) == d and MIG_NAME.match(os.path.basename(p))
               and p not in grand]
        if not new:
            continue
        for p in new:
            findings += check_migration_sql(p, "\n".join(read_lines(p)))
        base_files = [l for l in git("ls-tree", "--name-only", merge_base, d + "/").split("\n") if l]
        base_nums = []
        for f in base_files:
            m = MIG_NAME.match(os.path.basename(f))
            if m:
                base_nums.append(int(m.group(1)))
        journal = None
        base_tags = []
        jpath = mig.get("journal") or (d + "/meta/_journal.json")
        if order == "journal" and os.path.exists(jpath):
            with open(jpath, encoding="utf-8") as f:
                journal = json.load(f)
            try:
                bj = json.loads(git("show", "%s:%s" % (merge_base, jpath)))
                base_tags = [e.get("tag", "") for e in bj.get("entries", [])]
            except (RuntimeError, ValueError):
                base_tags = []
            for t in base_tags:
                m = re.match(r"(\d+)_", t)
                if m:
                    base_nums.append(int(m.group(1)))
        findings += check_migration_numbers(new, base_nums, journal, base_tags, order)
    return findings


def scan(base, cfg, mode):
    merge_base = git("merge-base", base, "HEAD").strip()
    diff = git("diff", "--unified=0", "--no-color", "--no-ext-diff", "--diff-filter=AMR", merge_base, "HEAD")
    added = parse_diff(diff)
    added_files = [l for l in git("diff", "--name-only", "--diff-filter=A", merge_base, "HEAD").split("\n") if l]
    rules = cfg.get("rules") or list(RULES)
    extra = cfg.get("exempt", [])
    findings = []
    for path, lines in sorted(added.items()):
        if not lines or is_exempt(path, extra):
            continue
        full = read_lines(path)
        if "emdash" in rules:
            findings += check_emdash(path, lines, full)
        if "colorbar" in rules:
            findings += check_colorbar(path, lines, full)
        if "byhand" in rules:
            findings += check_byhand(path, lines, full)
    if "migration" in rules:
        findings += run_migrations(cfg, merge_base, added_files, repo_name(cfg))
    return findings


def esc(s):
    return s.replace("%", "%25").replace("\r", "%0D").replace("\n", "%0A")


def report(findings, mode, blocking_from):
    level = "error" if mode == "block" else "warning"
    for rule, path, line, msg in findings:
        print("::%s file=%s,line=%d,title=house-rules %s::%s" % (level, esc(path).replace(",", "%2C"),
                                                                     line, rule, esc(msg)))
    counts = {r: 0 for r in RULES}
    for f in findings:
        counts[f[0]] = counts.get(f[0], 0) + 1
    lines = ["## House rules (%s mode)" % mode, ""]
    if mode == "warn":
        lines.append("Warn only until %s. Findings do not fail the job yet." % blocking_from)
        lines.append("")
    lines += ["| Rule | New findings |", "|---|---|"]
    lines += ["| %s | %d |" % (r, counts[r]) for r in RULES]
    lines.append("")
    for rule, path, line, msg in findings[:200]:
        lines.append("- `%s:%d` %s: %s" % (path, line, rule, msg))
    text = "\n".join(lines) + "\n"
    print(text)
    summary = os.environ.get("GITHUB_STEP_SUMMARY")
    if summary:
        with open(summary, "a", encoding="utf-8") as f:
            f.write(text)
    return counts


def main(argv=None):
    ap = argparse.ArgumentParser(description="House rules check (Check A)")
    ap.add_argument("--base", required=True, help="base ref, for example origin/main")
    ap.add_argument("--config", default=".house-rules.json")
    ap.add_argument("--mode", choices=["warn", "block"], default=None)
    a = ap.parse_args(argv)
    cfg = load_config(a.config)
    mode = a.mode or cfg.get("mode", "warn")
    findings = scan(a.base, cfg, mode)
    report(findings, mode, cfg.get("blocking_from", DEFAULT_BLOCKING_FROM))
    if mode == "block" and findings:
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
