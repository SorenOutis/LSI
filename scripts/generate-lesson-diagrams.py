#!/usr/bin/env python3
"""Regenerate lesson diagram SVGs from curriculum seeders.

Each seeder topic gives lessonTitle, subject, imageSrc, imageAlt and
imageCaption. The old SVGs repeated one dark template. This script keeps
the same files and labels but draws a light, plain timeline in the app
brand colour, sized to the number of diagram steps each file already has.

The timeline animates when the SVG is inline in the lesson page (CSS
classes `ld-step`, `ld-line`, `ld-flow`). The animation is gentle: a
soft pulse moves along the steps in order. Page CSS stops it when the
reader pauses the figure or reduces motion. Unused classes are harmless
when the file is opened as a plain image.

Run from the project root:  python3 scripts/generate-lesson-diagrams.py
"""

import glob
import html
import os
import re
import sys

INK = "#1c1917"
MUTED = "#78716c"
BRAND = "#d97757"
BRAND_SOFT = "#f5e6df"
LINE = "#e7e5e4"
WHITE = "#ffffff"

FONT = "Inter, 'Segoe UI', Arial, sans-serif"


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
    return html.escape(text, quote=False)


def steps_from_svg(path):
    src = open(path, encoding="utf-8").read()
    if '#d97757' in src and '#0b1220' not in src:
        # Already regenerated: circle numbers are white text at weight 700,
        # and the label lines after each number belong to that step.
        events = re.findall(
            r'font-size="16"[^>]*>(.*?)</text>', src, re.S
        )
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
    labels = re.findall(r'font-size="16"[^>]*>(.*?)</text>', src, re.S)
    labels = [html.unescape(re.sub(r"<[^>]+>", "", x)).strip() for x in labels]
    return [x for x in labels if x and not x.isdigit()]

def seeder_data(root):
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


def diagram(title, subject, caption, steps):
    w, h = 960, 540
    if not steps:
        steps = ["Overview"]
    n = len(steps)
    x0, x1 = 72, 888
    y_circle = 330
    out = []
    out.append(
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {w} {h}" '
        f'width="{w}" height="{h}" role="img">'
    )
    out.append(f'<rect width="{w}" height="{h}" fill="{WHITE}"/>')
    out.append(
        f'<rect x="48" y="52" width="864" height="172" rx="24" fill="{BRAND_SOFT}"/>'
    )
    out.append(
        f'<text x="72" y="96" font-family="{FONT}" font-size="13" '
        f'font-weight="700" letter-spacing="2" fill="{BRAND}">'
        f'{esc(subject.upper())}</text>'
    )
    y = 150
    for line in wrap(title, 42)[:3]:
        out.append(
            f'<text x="72" y="{y}" font-family="{FONT}" font-size="40" '
            f'font-weight="700" fill="{INK}">{esc(line)}</text>'
        )
        y += 50
    cy = y - 18
    for line in wrap(caption, 95)[:2]:
        out.append(
            f'<text x="72" y="{cy}" font-family="{FONT}" font-size="17" '
            f'fill="{MUTED}">{esc(line)}</text>'
        )
        cy += 26

    if n == 1:
        xs = [480]
    else:
        x0, x1 = 150, 810
        span = x1 - x0
        xs = [x0 + span * i / (n - 1) for i in range(n)]

    if n > 1:
        out.append(
            f'<line x1="{xs[0]:.0f}" y1="{y_circle}" x2="{xs[-1]:.0f}" '
            f'y2="{y_circle}" stroke="{LINE}" stroke-width="3"/>'
        )
        out.append(
            f'<line x1="{xs[0]:.0f}" y1="{y_circle}" x2="{xs[-1]:.0f}" '
            f'y2="{y_circle}" stroke="{BRAND}" stroke-width="3" '
            f'stroke-linecap="round" class="ld-flow"/>'
        )

    label_w = max(120, min(200, (x1 - x0) / max(n, 1) - 8))
    for i, (cx, label) in enumerate(zip(xs, steps), start=1):
        out.append(
            f'<circle cx="{cx:.0f}" cy="{y_circle}" r="21" fill="{BRAND}" '
            f'stroke="{WHITE}" stroke-width="4" class="ld-step" '
            f'style="animation-delay:{(i - 1) * 0.45:.2f}s"/>'
        )
        out.append(
            f'<text x="{cx:.0f}" y="{y_circle + 6}" text-anchor="middle" '
            f'font-family="{FONT}" font-size="16" font-weight="700" '
            f'fill="{WHITE}">{i}</text>'
        )
        ly = y_circle + 52
        for line in wrap(label, max(10, int(label_w / 9)))[:3]:
            out.append(
                f'<text x="{cx:.0f}" y="{ly}" text-anchor="middle" '
                f'font-family="{FONT}" font-size="16" fill="{INK}" '
                f'class="ld-step" '
                f'style="animation-delay:{(i - 1) * 0.45:.2f}s">'
                f'{esc(line)}</text>'
            )
            ly += 22

    out.append(
        f'<line x1="72" y1="492" x2="888" y2="492" stroke="{LINE}"/>'
    )
    out.append(
        f'<text x="72" y="518" font-family="{FONT}" font-size="12" '
        f'fill="{MUTED}">Learning Systems Institute</text>'
    )
    out.append("</svg>")
    return "\n".join(out) + "\n"


def main():
    root = os.getcwd()
    data = seeder_data(root)
    if not data:
        print("No seeder topics found.", file=sys.stderr)
        return 1

    written = 0
    for src, title, subject, caption in data:
        path = os.path.join("public", src.lstrip("/"))
        if not os.path.exists(path):
            print(f"missing {path}", file=sys.stderr)
            continue
        steps = steps_from_svg(path)
        svg = diagram(title, subject, caption, steps)
        with open(path, "w", encoding="utf-8", newline="\n") as fh:
            fh.write(svg)
        written += 1

    print(f"Wrote {written} lesson diagrams.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
