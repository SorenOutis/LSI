#!/usr/bin/env python3
"""Regenerate lesson diagram SVGs from curriculum seeders.

Each seeder topic gives lessonTitle, subject, imageSrc, imageAlt and
imageCaption. This generator renders theme-aware, topic-matched animated SVG
diagrams across six visual archetypes (curves, stack, schema, hub, cycle,
pipeline) using CSS custom properties with crisp light fallbacks (`#ffffff`).

All animations use lightweight CSS classes (`ld-step`, `ld-flow`, `ld-ring`,
`ld-card`, `ld-draw`) driven by `LessonProse.vue` and automatically pause when
the reader toggles "Pause animation" or prefers reduced motion.

Run from the project root:  python3 scripts/generate-lesson-diagrams.py
"""

import glob
import html
import json
import math
import os
import re
import sys

# Light-mode fallback hex tokens (also used when viewed as standalone images)
WHITE = "#ffffff"
SURFACE = "#f8f6f3"
INK = "#1c1917"
MUTED = "#78716c"
BRAND = "#d97757"
BRAND_SOFT = "#f5e6df"
LINE = "#e7e5e4"

# Theme-aware CSS custom properties with safe light fallbacks
V_BG = f"var(--ld-bg, {WHITE})"
V_SURFACE = f"var(--ld-surface, {SURFACE})"
V_INK = f"var(--ld-ink, {INK})"
V_MUTED = f"var(--ld-muted, {MUTED})"
V_BRAND = f"var(--ld-brand, {BRAND})"
V_BRAND_SOFT = f"var(--ld-brand-soft, {BRAND_SOFT})"
V_LINE = f"var(--ld-line, {LINE})"
V_DOT = "var(--ld-dot, rgba(120,113,108,0.16))"

FONT = "Inter, 'Segoe UI', Arial, sans-serif"
MONO = "'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, monospace"


def wrap(text, limit):
    words = html.unescape(text).split()
    lines, current = [], ""
    for word in words:
        if current and len(current) + 1 + len(word) > limit:
            lines.append(current)
            current = word
        else:
            current = f"{current} {word}".strip()
    if current:
        lines.append(current)
    return lines or [text]


def esc(text):
    return html.escape(text, quote=True)


def steps_from_svg(path):
    src = open(path, encoding="utf-8").read()

    # 1. Exact idempotent recovery from data-steps attribute
    match = re.search(r'data-steps="([^"]+)"', src)
    if match:
        try:
            parsed = json.loads(html.unescape(match.group(1)))
            if isinstance(parsed, list) and all(isinstance(x, str) for x in parsed):
                return [x.strip() for x in parsed if x.strip()]
        except json.JSONDecodeError:
            pass

    # 2. Legacy v3 timeline SVG recovery
    if "#d97757" in src and "#0b1220" not in src:
        events = re.findall(r'font-size="16"[^>]*>(.*?)</text>', src, re.S)
        steps, current = [], None
        for raw in events:
            text = html.unescape(re.sub(r"<[^>]+>", "", raw)).strip()
            if not text:
                continue
            if text.isdigit() and f'fill="#ffffff">{text}</text>' in src:
                if current:
                    steps.append(" ".join(current))
                current = []
                continue
            if current is not None:
                current.append(text)
        if current:
            steps.append(" ".join(current))
        return steps

    # 3. Legacy dark SVG recovery
    labels = re.findall(r'font-size="16"[^>]*>(.*?)</text>', src, re.S)
    labels = [html.unescape(re.sub(r"<[^>]+>", "", x)).strip() for x in labels]
    return [x for x in labels if x and not x.isdigit()]


def seeder_data():
    """Parse topic(...) blocks: (imageSrc, lessonTitle, subject, caption)."""
    found = []
    pattern = re.compile(
        r"lessonTitle:\s*'((?:[^'\\]|\\')*)'.*?subject:\s*'((?:[^'\\]|\\')*)'.*?"
        r"imageSrc:\s*'([^']+)'.*?imageCaption:\s*'((?:[^'\\]|\\')*)'",
        re.S,
    )
    for php in sorted(glob.glob("database/seeders/Curriculum/*Curriculum.php")):
        if php.endswith("CourseCurriculum.php"):
            continue
        text = open(php, encoding="utf-8").read()
        for title, subject, src, caption in pattern.findall(text):
            found.append(
                (
                    src.replace("\\'", "'"),
                    title.replace("\\'", "'"),
                    subject.replace("\\'", "'"),
                    caption.replace("\\'", "'"),
                )
            )
    return found


def pick_archetype(title, subject, src):
    hay = f"{title} {subject} {src}".lower()
    if any(
        k in hay
        for k in (
            "big-o",
            "complexity",
            "algorithm analysis",
            "scaling",
            "optimization",
            "gradient",
            "loss",
            "training",
            "performance",
        )
    ):
        return "curves"
    if any(
        k in hay
        for k in (
            "http",
            "dns",
            "lifecycle",
            "request",
            "event loop",
            "git",
            "branch",
            "ci/cd",
            "ci-cd",
            "deploy",
            "feedback",
            "iteration",
            "loop",
        )
    ):
        return "cycle"
    if any(
        k in hay
        for k in (
            "sql",
            "database",
            "relational",
            "schema",
            "normaliz",
            "join",
            "query",
            "transaction",
        )
    ):
        return "schema"
    if any(
        k in hay
        for k in (
            "layer",
            "osi",
            "tcp",
            "network",
            "linux",
            "kernel",
            "operating system",
            "cloud",
            "container",
            "docker",
            "kubernetes",
            "architecture",
            "firewall",
            "defense",
            "memory",
            "stack",
            "queue",
            "heap",
        )
    ):
        return "stack"
    if any(
        k in hay
        for k in (
            "oop",
            "object-oriented",
            "design pattern",
            "solid",
            "security",
            "cryptography",
            "auth",
            "neural",
            "machine learning",
            "ai",
            "principle",
            "foundation",
            "support",
            "troubleshoot",
            "tree",
            "graph",
        )
    ):
        return "hub"
    return "pipeline"


def svg_header(w, h, subject, title, steps, archetype):
    steps_attr = esc(json.dumps(steps, ensure_ascii=False))
    out = [
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {w} {h}" '
        f'width="{w}" height="{h}" role="img" '
        f'data-archetype="{archetype}" data-steps="{steps_attr}">',
        "<defs>",
        '  <pattern id="ld-dots" width="24" height="24" patternUnits="userSpaceOnUse">',
        f'    <circle cx="2" cy="2" r="1.2" fill="{V_DOT}"/>',
        "  </pattern>",
        "</defs>",
        f'<rect width="{w}" height="{h}" fill="{V_BG}"/>',
        f'<rect width="{w}" height="{h}" fill="url(#ld-dots)"/>',
        # Compact editorial top bar (no duplicated caption block)
        f'<text x="48" y="48" font-family="{MONO}" font-size="11" '
        f'font-weight="700" letter-spacing="1.8" fill="{V_BRAND}">'
        f"{esc(subject.upper())}</text>",
        f'<text x="48" y="80" font-family="{FONT}" font-size="24" '
        f'font-weight="700" fill="{V_INK}">'
        f"{esc(wrap(title, 54)[0])}</text>",
        f'<line x1="48" y1="100" x2="{w - 48}" y2="100" stroke="{V_LINE}" stroke-width="1"/>',
    ]
    return out


def render_curves(title, subject, steps):
    w, h = 960, 520
    out = svg_header(w, h, subject, title, steps, "curves")

    # Coordinate frame
    gx0, gy0, gx1, gy1 = 96, 134, 620, 366
    out.append(
        f'<rect x="{gx0 - 24}" y="{gy0 - 14}" width="{gx1 - gx0 + 44}" '
        f'height="{gy1 - gy0 + 48}" rx="18" fill="{V_SURFACE}" '
        f'stroke="{V_LINE}" stroke-width="1.2"/>'
    )
    # Subtle grid lines
    for frac in (0.25, 0.5, 0.75):
        yy = gy0 + (gy1 - gy0) * frac
        out.append(
            f'<line x1="{gx0}" y1="{yy:.0f}" x2="{gx1}" y2="{yy:.0f}" '
            f'stroke="{V_LINE}" stroke-width="1" stroke-dasharray="4 6"/>'
        )
    # Axes
    out.append(
        f'<line x1="{gx0}" y1="{gy1}" x2="{gx1}" y2="{gy1}" stroke="{V_MUTED}" stroke-width="1.5"/>'
    )
    out.append(
        f'<line x1="{gx0}" y1="{gy0}" x2="{gx0}" y2="{gy1}" stroke="{V_MUTED}" stroke-width="1.5"/>'
    )
    out.append(
        f'<text x="{gx1}" y="{gy1 + 22}" text-anchor="end" font-family="{MONO}" '
        f'font-size="11" fill="{V_MUTED}">input size (n) →</text>'
    )
    out.append(
        f'<text x="{gx0 + 6}" y="{gy0 + 12}" font-family="{MONO}" '
        f'font-size="11" fill="{V_MUTED}">cost</text>'
    )

    # 4 growth curves with staggered animated flow
    curves = [
        ("O(1)", f"M {gx0} {gy1 - 24} L {gx1 - 12} {gy1 - 24}", gx1 - 16, gy1 - 32, 0.0, 2.2),
        (
            "O(log n)",
            f"M {gx0} {gy1 - 22} Q {gx0 + 140} {gy1 - 74}, {gx1 - 12} {gy1 - 92}",
            gx1 - 16,
            gy1 - 102,
            0.35,
            2.4,
        ),
        (
            "O(n)",
            f"M {gx0} {gy1 - 16} L {gx1 - 16} {gy0 + 68}",
            gx1 - 20,
            gy0 + 60,
            0.7,
            2.6,
        ),
        (
            "O(n²)",
            f"M {gx0} {gy1 - 10} Q {gx0 + 250} {gy1 - 18}, {gx0 + 355} {gy0 + 18}",
            gx0 + 365,
            gy0 + 26,
            1.05,
            3.0,
        ),
    ]
    for idx, (label, d, lx, ly, delay, sw) in enumerate(curves):
        is_brand = idx >= 2
        stroke = V_BRAND if is_brand else V_MUTED
        out.append(
            f'<path d="{d}" fill="none" stroke="{stroke}" stroke-width="{sw}" '
            f'stroke-linecap="round" opacity="0.3"/>'
        )
        out.append(
            f'<path d="{d}" fill="none" stroke="{V_BRAND if idx == 3 else stroke}" '
            f'stroke-width="{sw}" stroke-linecap="round" class="ld-flow" '
            f'style="animation-delay:{delay:.2f}s"/>'
        )
        out.append(
            f'<text x="{lx}" y="{ly}" text-anchor="end" font-family="{MONO}" '
            f'font-size="12" font-weight="700" fill="{V_BRAND if is_brand else V_MUTED}">'
            f"{label}</text>"
        )

    # Right column: animated step cards
    n = max(1, min(len(steps), 5))
    card_x = 668
    card_w = 244
    gap = 12
    total_h = 266
    card_h = (total_h - gap * (n - 1)) / n
    for i, label in enumerate(steps[:n]):
        cy = 120 + i * (card_h + gap)
        delay = i * 0.42
        out.append(
            f'<g class="ld-card" style="animation-delay:{delay:.2f}s">'
            f'<rect x="{card_x}" y="{cy:.0f}" width="{card_w}" height="{card_h:.0f}" '
            f'rx="14" fill="{V_SURFACE}" stroke="{V_LINE}" stroke-width="1.2"/>'
            f'<circle cx="{card_x + 24}" cy="{cy + card_h / 2:.0f}" r="13" '
            f'fill="{V_BRAND}" class="ld-step" style="animation-delay:{delay:.2f}s"/>'
            f'<text x="{card_x + 24}" y="{cy + card_h / 2 + 5:.0f}" text-anchor="middle" '
            f'font-family="{MONO}" font-size="12" font-weight="700" fill="{WHITE}">{i + 1}</text>'
        )
        lines = wrap(label, 22)[:2]
        ty = cy + card_h / 2 - (len(lines) - 1) * 9 + 5
        for line in lines:
            out.append(
                f'<text x="{card_x + 48}" y="{ty:.0f}" font-family="{FONT}" '
                f'font-size="14" font-weight="600" fill="{V_INK}">{esc(line)}</text>'
            )
            ty += 18
        out.append("</g>")

    # Bottom animated progress strip
    out.append(
        f'<line x1="72" y1="448" x2="888" y2="448" stroke="{V_LINE}" stroke-width="3" stroke-linecap="round"/>'
    )
    out.append(
        f'<line x1="72" y1="448" x2="888" y2="448" stroke="{V_BRAND}" stroke-width="3" '
        f'stroke-linecap="round" class="ld-flow"/>'
    )
    out.append(
        f'<text x="72" y="482" font-family="{MONO}" font-size="11" fill="{V_MUTED}">'
        f"LSIv2 · animated concept visual</text>"
    )
    out.append("</svg>")
    return "\n".join(out) + "\n"


def render_stack(title, subject, steps):
    w, h = 960, 520
    out = svg_header(w, h, subject, title, steps, "stack")

    n = max(1, min(len(steps), 5))
    x_bar = 148
    bar_w = 664
    gap = 16
    area_top = 132
    area_h = 324
    bar_h = min(68, (area_h - gap * (n - 1)) / n)
    start_y = area_top + (area_h - (bar_h * n + gap * (n - 1))) / 2

    # Vertical animated signal rails on left and right
    if n > 1:
        y_first = start_y + bar_h / 2
        y_last = start_y + (n - 1) * (bar_h + gap) + bar_h / 2
        for rx in (100, 860):
            out.append(
                f'<line x1="{rx}" y1="{y_first:.0f}" x2="{rx}" y2="{y_last:.0f}" '
                f'stroke="{V_LINE}" stroke-width="2.5"/>'
            )
            out.append(
                f'<line x1="{rx}" y1="{y_first:.0f}" x2="{rx}" y2="{y_last:.0f}" '
                f'stroke="{V_BRAND}" stroke-width="2.5" stroke-linecap="round" class="ld-flow"/>'
            )

    for i, label in enumerate(steps[:n]):
        by = start_y + i * (bar_h + gap)
        cy = by + bar_h / 2
        delay = i * 0.45
        out.append(f'<g class="ld-card" style="animation-delay:{delay:.2f}s">')
        out.append(
            f'<rect x="{x_bar}" y="{by:.0f}" width="{bar_w}" height="{bar_h:.0f}" '
            f'rx="16" fill="{V_SURFACE}" stroke="{V_LINE}" stroke-width="1.3"/>'
        )
        # Left pulse ring + numbered badge
        out.append(
            f'<circle cx="{x_bar + 34}" cy="{cy:.0f}" r="16" fill="none" '
            f'stroke="{V_BRAND}" stroke-width="1.5" class="ld-ring" '
            f'style="animation-delay:{delay:.2f}s"/>'
        )
        out.append(
            f'<circle cx="{x_bar + 34}" cy="{cy:.0f}" r="15" fill="{V_BRAND}" '
            f'class="ld-step" style="animation-delay:{delay:.2f}s"/>'
        )
        out.append(
            f'<text x="{x_bar + 34}" y="{cy + 5:.0f}" text-anchor="middle" '
            f'font-family="{MONO}" font-size="13" font-weight="700" fill="{WHITE}">{i + 1}</text>'
        )
        out.append(
            f'<text x="{x_bar + 68}" y="{cy + 6:.0f}" font-family="{FONT}" '
            f'font-size="17" font-weight="600" fill="{V_INK}">{esc(label)}</text>'
        )
        out.append(
            f'<text x="{x_bar + bar_w - 24}" y="{cy + 5:.0f}" text-anchor="end" '
            f'font-family="{MONO}" font-size="11" font-weight="600" fill="{V_MUTED}">'
            f"LAYER 0{i + 1}</text>"
        )
        # Connector ticks to vertical rails
        out.append(
            f'<line x1="100" y1="{cy:.0f}" x2="{x_bar}" y2="{cy:.0f}" stroke="{V_LINE}" stroke-width="2"/>'
        )
        out.append(
            f'<line x1="{x_bar + bar_w}" y1="{cy:.0f}" x2="860" y2="{cy:.0f}" stroke="{V_LINE}" stroke-width="2"/>'
        )
        out.append("</g>")

    out.append(
        f'<text x="48" y="492" font-family="{MONO}" font-size="11" fill="{V_MUTED}">'
        f"LSIv2 · layered architecture flow</text>"
    )
    out.append("</svg>")
    return "\n".join(out) + "\n"


def render_schema(title, subject, steps):
    w, h = 960, 520
    out = svg_header(w, h, subject, title, steps, "schema")

    n = max(1, min(len(steps), 4))
    cols = 2 if n > 1 else 1
    rows = math.ceil(n / cols)
    card_w = 340 if cols == 2 else 460
    card_h = 136 if rows == 2 else 184
    gap_x = 120
    gap_y = 48
    total_w = cols * card_w + (cols - 1) * gap_x
    total_h = rows * card_h + (rows - 1) * gap_y
    sx = (w - total_w) / 2
    sy = 126 + (336 - total_h) / 2

    centers = []
    for i in range(n):
        c = i % cols
        r = i // cols
        cx = sx + c * (card_w + gap_x) + card_w / 2
        cy = sy + r * (card_h + gap_y) + card_h / 2
        centers.append((cx, cy))

    # Animated relational join connectors between entity cards
    for i in range(n - 1):
        x1, y1 = centers[i]
        x2, y2 = centers[i + 1]
        out.append(
            f'<line x1="{x1:.0f}" y1="{y1:.0f}" x2="{x2:.0f}" y2="{y2:.0f}" '
            f'stroke="{V_LINE}" stroke-width="2.5"/>'
        )
        out.append(
            f'<line x1="{x1:.0f}" y1="{y1:.0f}" x2="{x2:.0f}" y2="{y2:.0f}" '
            f'stroke="{V_BRAND}" stroke-width="2.5" stroke-linecap="round" '
            f'class="ld-flow" style="animation-delay:{i * 0.4:.2f}s"/>'
        )

    for i, label in enumerate(steps[:n]):
        c = i % cols
        r = i // cols
        x = sx + c * (card_w + gap_x)
        y = sy + r * (card_h + gap_y)
        delay = i * 0.45
        out.append(f'<g class="ld-card" style="animation-delay:{delay:.2f}s">')
        out.append(
            f'<rect x="{x:.0f}" y="{y:.0f}" width="{card_w}" height="{card_h}" '
            f'rx="16" fill="{V_SURFACE}" stroke="{V_LINE}" stroke-width="1.3"/>'
        )
        # Table header strip
        out.append(
            f'<path d="M {x + 16:.0f} {y:.0f} H {x + card_w - 16:.0f} '
            f'Q {x + card_w:.0f} {y:.0f} {x + card_w:.0f} {y + 16:.0f} '
            f'V {y + 42:.0f} H {x:.0f} V {y + 16:.0f} '
            f'Q {x:.0f} {y:.0f} {x + 16:.0f} {y:.0f} Z" fill="{V_BRAND_SOFT}"/>'
        )
        out.append(
            f'<circle cx="{x + 22:.0f}" cy="{y + 21:.0f}" r="9" fill="{V_BRAND}" '
            f'class="ld-step" style="animation-delay:{delay:.2f}s"/>'
        )
        out.append(
            f'<text x="{x + 22:.0f}" y="{y + 25:.0f}" text-anchor="middle" '
            f'font-family="{MONO}" font-size="10" font-weight="700" fill="{WHITE}">{i + 1}</text>'
        )
        out.append(
            f'<text x="{x + 40:.0f}" y="{y + 26:.0f}" font-family="{FONT}" '
            f'font-size="14" font-weight="700" fill="{V_INK}">'
            f"{esc(wrap(label, 28)[0])}</text>"
        )
        # Symbolic schema rows
        row_labels = [("PK", "id"), ("KEY", "ref_id"), ("VAL", "state")]
        for ri, (badge, col_name) in enumerate(row_labels[:2]):
            ry = y + 68 + ri * 30
            out.append(
                f'<rect x="{x + 18:.0f}" y="{ry - 12:.0f}" width="38" height="18" '
                f'rx="6" fill="{V_BG}" stroke="{V_LINE}" stroke-width="1"/>'
            )
            out.append(
                f'<text x="{x + 37:.0f}" y="{ry + 1:.0f}" text-anchor="middle" '
                f'font-family="{MONO}" font-size="9.5" font-weight="700" fill="{V_BRAND}">'
                f"{badge}</text>"
            )
            out.append(
                f'<text x="{x + 68:.0f}" y="{ry + 1:.0f}" font-family="{MONO}" '
                f'font-size="12" fill="{V_MUTED}">{col_name}_{i + 1}</text>'
            )
            out.append(
                f'<line x1="{x + 148:.0f}" y1="{ry - 3:.0f}" x2="{x + card_w - 22:.0f}" '
                f'y2="{ry - 3:.0f}" stroke="{V_LINE}" stroke-width="4" stroke-linecap="round"/>'
            )
        out.append("</g>")

    out.append(
        f'<text x="48" y="492" font-family="{MONO}" font-size="11" fill="{V_MUTED}">'
        f"LSIv2 · relational data model</text>"
    )
    out.append("</svg>")
    return "\n".join(out) + "\n"


def render_cycle(title, subject, steps):
    w, h = 960, 520
    out = svg_header(w, h, subject, title, steps, "cycle")

    n = max(1, min(len(steps), 5))
    cx_mid, cy_mid = 480, 294
    rx_loop, ry_loop = 310, 126

    # Animated loop track
    out.append(
        f'<ellipse cx="{cx_mid}" cy="{cy_mid}" rx="{rx_loop}" ry="{ry_loop}" '
        f'fill="none" stroke="{V_LINE}" stroke-width="2.5"/>'
    )
    out.append(
        f'<ellipse cx="{cx_mid}" cy="{cy_mid}" rx="{rx_loop}" ry="{ry_loop}" '
        f'fill="none" stroke="{V_BRAND}" stroke-width="2.5" '
        f'stroke-linecap="round" class="ld-flow"/>'
    )

    # Center label
    out.append(
        f'<circle cx="{cx_mid}" cy="{cy_mid}" r="42" fill="{V_BRAND_SOFT}" '
        f'stroke="{V_BRAND}" stroke-width="1.2" class="ld-ring"/>'
    )
    out.append(
        f'<text x="{cx_mid}" y="{cy_mid + 4}" text-anchor="middle" '
        f'font-family="{MONO}" font-size="11" font-weight="700" fill="{V_BRAND}">'
        f"LOOP</text>"
    )

    # Place stage cards cleanly around the ellipse
    for i, label in enumerate(steps[:n]):
        angle = -math.pi / 2 + (2 * math.pi * i / n)
        px = cx_mid + rx_loop * math.cos(angle)
        py = cy_mid + ry_loop * math.sin(angle)
        delay = i * 0.45
        card_w, card_h = 192, 60
        bx = max(48, min(w - 48 - card_w, px - card_w / 2))
        by = max(116, min(h - 52 - card_h, py - card_h / 2))

        out.append(f'<g class="ld-card" style="animation-delay:{delay:.2f}s">')
        out.append(
            f'<rect x="{bx:.0f}" y="{by:.0f}" width="{card_w}" height="{card_h}" '
            f'rx="14" fill="{V_SURFACE}" stroke="{V_LINE}" stroke-width="1.3"/>'
        )
        out.append(
            f'<circle cx="{bx + 24:.0f}" cy="{by + card_h / 2:.0f}" r="13" '
            f'fill="{V_BRAND}" class="ld-step" style="animation-delay:{delay:.2f}s"/>'
        )
        out.append(
            f'<text x="{bx + 24:.0f}" y="{by + card_h / 2 + 4:.0f}" text-anchor="middle" '
            f'font-family="{MONO}" font-size="11.5" font-weight="700" fill="{WHITE}">{i + 1}</text>'
        )
        lines = wrap(label, 16)[:2]
        ty = by + card_h / 2 - (len(lines) - 1) * 8 + 4
        for line in lines:
            out.append(
                f'<text x="{bx + 46:.0f}" y="{ty:.0f}" font-family="{FONT}" '
                f'font-size="13.5" font-weight="600" fill="{V_INK}">{esc(line)}</text>'
            )
            ty += 16
        out.append("</g>")

    out.append(
        f'<text x="48" y="496" font-family="{MONO}" font-size="11" fill="{V_MUTED}">'
        f"LSIv2 · live cycle flow</text>"
    )
    out.append("</svg>")
    return "\n".join(out) + "\n"


def render_hub(title, subject, steps):
    w, h = 960, 520
    out = svg_header(w, h, subject, title, steps, "hub")

    n = max(1, min(len(steps), 5))
    cx, cy = 480, 296
    card_w, card_h = 228, 72

    # Position satellite cards cleanly left/right around center hub
    positions = []
    if n == 1:
        positions = [(cx, 396)]
    elif n == 2:
        positions = [(210, cy), (750, cy)]
    elif n == 3:
        positions = [(210, 224), (750, 224), (480, 412)]
    elif n == 4:
        positions = [(205, 210), (755, 210), (205, 386), (755, 386)]
    else:
        positions = [(205, 198), (755, 198), (205, 344), (755, 344), (480, 434)]

    # Animated signal rays from center hub to each satellite
    for i, (px, py) in enumerate(positions[:n]):
        delay = i * 0.4
        out.append(
            f'<line x1="{cx}" y1="{cy}" x2="{px:.0f}" y2="{py:.0f}" '
            f'stroke="{V_LINE}" stroke-width="2.2"/>'
        )
        out.append(
            f'<line x1="{cx}" y1="{cy}" x2="{px:.0f}" y2="{py:.0f}" '
            f'stroke="{V_BRAND}" stroke-width="2.2" stroke-linecap="round" '
            f'class="ld-flow" style="animation-delay:{delay:.2f}s"/>'
        )

    # Center hub with sonar ripple ring
    out.append(
        f'<circle cx="{cx}" cy="{cy}" r="54" fill="none" stroke="{V_BRAND}" '
        f'stroke-width="1.5" class="ld-ring"/>'
    )
    out.append(
        f'<circle cx="{cx}" cy="{cy}" r="50" fill="{V_BRAND_SOFT}" '
        f'stroke="{V_BRAND}" stroke-width="1.8" class="ld-step"/>'
    )
    hub_word = wrap(subject, 12)[0]
    out.append(
        f'<text x="{cx}" y="{cy + 4}" text-anchor="middle" font-family="{MONO}" '
        f'font-size="11.5" font-weight="700" fill="{V_BRAND}">{esc(hub_word.upper())}</text>'
    )

    for i, (label, (px, py)) in enumerate(zip(steps[:n], positions[:n])):
        delay = i * 0.42
        bx = px - card_w / 2
        by = py - card_h / 2
        out.append(f'<g class="ld-card" style="animation-delay:{delay:.2f}s">')
        out.append(
            f'<rect x="{bx:.0f}" y="{by:.0f}" width="{card_w}" height="{card_h}" '
            f'rx="16" fill="{V_SURFACE}" stroke="{V_LINE}" stroke-width="1.3"/>'
        )
        out.append(
            f'<circle cx="{bx + 26:.0f}" cy="{by + card_h / 2:.0f}" r="13" '
            f'fill="{V_BRAND}" class="ld-step" style="animation-delay:{delay:.2f}s"/>'
        )
        out.append(
            f'<text x="{bx + 26:.0f}" y="{by + card_h / 2 + 4:.0f}" text-anchor="middle" '
            f'font-family="{MONO}" font-size="12" font-weight="700" fill="{WHITE}">{i + 1}</text>'
        )
        lines = wrap(label, 19)[:2]
        ty = by + card_h / 2 - (len(lines) - 1) * 9 + 5
        for line in lines:
            out.append(
                f'<text x="{bx + 50:.0f}" y="{ty:.0f}" font-family="{FONT}" '
                f'font-size="14" font-weight="600" fill="{V_INK}">{esc(line)}</text>'
            )
            ty += 18
        out.append("</g>")

    out.append(
        f'<text x="48" y="496" font-family="{MONO}" font-size="11" fill="{V_MUTED}">'
        f"LSIv2 · connected concept map</text>"
    )
    out.append("</svg>")
    return "\n".join(out) + "\n"


def render_pipeline(title, subject, steps):
    w, h = 960, 520
    out = svg_header(w, h, subject, title, steps, "pipeline")

    n = max(1, min(len(steps), 5))
    gap = 20
    pad_x = 56
    card_w = (w - 2 * pad_x - gap * (n - 1)) / n
    card_h = 186
    card_y = 204
    rail_y = 166

    xs = [pad_x + i * (card_w + gap) + card_w / 2 for i in range(n)]

    # Animated signal rail above cards
    if n > 1:
        out.append(
            f'<line x1="{xs[0]:.0f}" y1="{rail_y}" x2="{xs[-1]:.0f}" y2="{rail_y}" '
            f'stroke="{V_LINE}" stroke-width="3" stroke-linecap="round"/>'
        )
        out.append(
            f'<line x1="{xs[0]:.0f}" y1="{rail_y}" x2="{xs[-1]:.0f}" y2="{rail_y}" '
            f'stroke="{V_BRAND}" stroke-width="3" stroke-linecap="round" class="ld-flow"/>'
        )

    for i, (cx, label) in enumerate(zip(xs, steps[:n])):
        delay = i * 0.42
        bx = pad_x + i * (card_w + gap)

        # Connector drop from rail to card
        out.append(
            f'<line x1="{cx:.0f}" y1="{rail_y + 16}" x2="{cx:.0f}" y2="{card_y}" '
            f'stroke="{V_LINE}" stroke-width="1.5"/>'
        )
        # Pulse ring + stage node on rail
        out.append(
            f'<circle cx="{cx:.0f}" cy="{rail_y}" r="18" fill="none" '
            f'stroke="{V_BRAND}" stroke-width="1.5" class="ld-ring" '
            f'style="animation-delay:{delay:.2f}s"/>'
        )
        out.append(
            f'<circle cx="{cx:.0f}" cy="{rail_y}" r="17" fill="{V_BRAND}" '
            f'stroke="{V_BG}" stroke-width="3" class="ld-step" '
            f'style="animation-delay:{delay:.2f}s"/>'
        )
        out.append(
            f'<text x="{cx:.0f}" y="{rail_y + 5:.0f}" text-anchor="middle" '
            f'font-family="{MONO}" font-size="13" font-weight="700" fill="{WHITE}">{i + 1}</text>'
        )

        # Stage card
        out.append(f'<g class="ld-card" style="animation-delay:{delay:.2f}s">')
        out.append(
            f'<rect x="{bx:.0f}" y="{card_y}" width="{card_w:.0f}" height="{card_h}" '
            f'rx="18" fill="{V_SURFACE}" stroke="{V_LINE}" stroke-width="1.3"/>'
        )
        out.append(
            f'<text x="{cx:.0f}" y="{card_y + 34}" text-anchor="middle" '
            f'font-family="{MONO}" font-size="10.5" font-weight="700" '
            f'letter-spacing="1.4" fill="{V_BRAND}">STEP 0{i + 1}</text>'
        )
        lines = wrap(label, max(12, int(card_w / 10.5)))[:3]
        ly = card_y + 84 - (len(lines) - 1) * 10
        for line in lines:
            out.append(
                f'<text x="{cx:.0f}" y="{ly:.0f}" text-anchor="middle" '
                f'font-family="{FONT}" font-size="16" font-weight="600" '
                f'fill="{V_INK}">{esc(line)}</text>'
            )
            ly += 24
        # Bottom subtle accent bar inside card
        bar_inset = 28
        out.append(
            f'<rect x="{bx + bar_inset:.0f}" y="{card_y + card_h - 24}" '
            f'width="{max(24, card_w - 2 * bar_inset):.0f}" height="4" rx="2" '
            f'fill="{V_BRAND_SOFT}"/>'
        )
        out.append("</g>")

    out.append(
        f'<text x="48" y="476" font-family="{MONO}" font-size="11" fill="{V_MUTED}">'
        f"LSIv2 · step-by-step pipeline</text>"
    )
    out.append("</svg>")
    return "\n".join(out) + "\n"


def diagram(title, subject, caption, steps, src=""):
    if not steps:
        steps = ["Overview"]
    archetype = pick_archetype(title, subject, src)
    if archetype == "curves":
        return render_curves(title, subject, steps)
    if archetype == "stack":
        return render_stack(title, subject, steps)
    if archetype == "schema":
        return render_schema(title, subject, steps)
    if archetype == "cycle":
        return render_cycle(title, subject, steps)
    if archetype == "hub":
        return render_hub(title, subject, steps)
    return render_pipeline(title, subject, steps)


def main():
    data = seeder_data()
    if not data:
        print("No seeder topics found.", file=sys.stderr)
        return 1

    written = 0
    counts = {}
    for src, title, subject, caption in data:
        path = os.path.join("public", src.lstrip("/"))
        if not os.path.exists(path):
            print(f"missing {path}", file=sys.stderr)
            continue
        steps = steps_from_svg(path)
        archetype = pick_archetype(title, subject, src)
        counts[archetype] = counts.get(archetype, 0) + 1
        svg = diagram(title, subject, caption, steps, src)
        with open(path, "w", encoding="utf-8", newline="\n") as fh:
            fh.write(svg)
        written += 1

    summary = ", ".join(f"{k}={v}" for k, v in sorted(counts.items()))
    print(f"Wrote {written} lesson diagrams ({summary}).")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
