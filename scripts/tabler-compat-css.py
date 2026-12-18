#!/usr/bin/env python3
"""
Build laravel/public/assets/tabler/css/tabler-compat.css: fallbacks that let Tabler render on older Safari
(iOS 14 to 15.3, e.g. the shop-floor iPad).

Tabler 1.6 writes its colours with oklch() (Safari 15.4+), color-mix() (16.2+), relative oklch(from ...) (16.4+)
and light-dark() (17.5+). Older Safari can't read any of them, so text, borders and backgrounds lose their
colours. This script rewrites every declaration that uses them into plain rgb()/rgba(), inside
`@supports not (color: oklch(0% 0 0))`, so browsers that understand oklch never apply it.

  - oklch(L C H) becomes the exact sRGB colour.
  - color-mix(in oklab, var(--tblr-x) P%, transparent) becomes rgba(var(--tblr-x-rgb), P), which still follows
    the theme at run time.
  - light-dark(a, b) takes `a` on the normal selector and `b` on a copy under [data-bs-theme=dark] (the theme
    script sets that attribute on <html> for the dark theme).
  - Anything else (relative colours, mixes of two colours) is worked out from Tabler's own variables for that
    theme. Declarations that can't be worked out (e.g. currentColor mixes) are left out.

Rerun after upgrading Tabler:  python3 scripts/tabler-compat-css.py
"""
import math
import os
import re
import sys

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'laravel', 'public', 'assets', 'tabler', 'css')
SRC = os.path.join(ROOT, 'tabler.min.css')
OUT = os.path.join(ROOT, 'tabler-compat.css')

MODERN = ('oklch(', 'color-mix(', 'light-dark(')
DARK = '[data-bs-theme=dark]'


# ---------- parsing ----------------------------------------------------------------------------------------------

def strip_comments(css):
    return re.sub(r'/\*.*?\*/', '', css, flags=re.S)


def parse(css):
    """A list of nodes: ('rule', selector, [declarations]) or ('at', prelude, [nodes]) or ('raw', text)."""
    pos = 0

    def block(i):
        nodes, buf = [], ''
        while i < len(css):
            ch = css[i]
            if ch in '"\'':
                j = css.index(ch, i + 1)
                buf += css[i:j + 1]
                i = j + 1
                continue
            if ch == '{':
                prelude = buf.strip()
                buf = ''
                if prelude.startswith('@') and not prelude.startswith(('@font-face', '@page', '@property')) and not re.match(r'@(-webkit-)?keyframes', prelude):
                    children, i = block(i + 1)
                    nodes.append(('at', prelude, children))
                else:
                    depth, j = 1, i + 1
                    while depth:
                        if css[j] == '{':
                            depth += 1
                        elif css[j] == '}':
                            depth -= 1
                        j += 1
                    body = css[i + 1:j - 1]
                    if '{' in body:   # keyframes and the like: not ours to touch
                        nodes.append(('raw', prelude + '{' + body + '}'))
                    else:
                        nodes.append(('rule', prelude, split_decls(body)))
                    i = j
                continue
            if ch == '}':
                return nodes, i + 1
            if ch == ';' and buf.strip().startswith('@'):
                buf = ''
                i += 1
                continue
            buf += ch
            i += 1
        return nodes, i

    nodes, _ = block(pos)
    return nodes


def split_top(text, sep):
    """Split on `sep` outside parentheses and quotes."""
    out, depth, buf, quote = [], 0, '', None
    for ch in text:
        if quote:
            buf += ch
            if ch == quote:
                quote = None
            continue
        if ch in '"\'':
            quote = ch
        elif ch == '(':
            depth += 1
        elif ch == ')':
            depth -= 1
        if ch == sep and depth == 0:
            out.append(buf)
            buf = ''
        else:
            buf += ch
    out.append(buf)
    return out


def split_decls(body):
    decls = []
    for d in split_top(body, ';'):
        if ':' not in d:
            continue
        prop, val = d.split(':', 1)
        decls.append((prop.strip(), val.strip()))
    return decls


# ---------- colour maths -----------------------------------------------------------------------------------------

def srgb_to_linear(c):
    return c / 12.92 if c <= 0.04045 else ((c + 0.055) / 1.055) ** 2.4


def linear_to_srgb(c):
    return 12.92 * c if c <= 0.0031308 else 1.055 * (c ** (1 / 2.4)) - 0.055


def oklab_to_rgb(L, a, b):
    l_ = L + 0.3963377774 * a + 0.2158037573 * b
    m_ = L - 0.1055613458 * a - 0.0638541728 * b
    s_ = L - 0.0894841775 * a - 1.2914855480 * b
    l, m, s = l_ ** 3, m_ ** 3, s_ ** 3
    r = 4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s
    g = -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s
    bl = -0.0041960863 * l - 0.7034186147 * m + 1.7076147010 * s
    return tuple(min(1.0, max(0.0, linear_to_srgb(max(0.0, x)))) for x in (r, g, bl))


def rgb_to_oklab(r, g, b):
    r, g, b = srgb_to_linear(r), srgb_to_linear(g), srgb_to_linear(b)
    l = 0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b
    m = 0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b
    s = 0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b
    l, m, s = (math.copysign(abs(x) ** (1 / 3), x) for x in (l, m, s))
    return (0.2104542553 * l + 0.7936177850 * m - 0.0040720468 * s,
            1.9779984951 * l - 2.4285922050 * m + 0.4505937099 * s,
            0.0259040371 * l + 0.7827717662 * m - 0.8086757660 * s)


def oklch_to_rgb(L, C, H):
    h = math.radians(H)
    return oklab_to_rgb(L, C * math.cos(h), C * math.sin(h))


def rgb_to_oklch(r, g, b):
    L, a, bb = rgb_to_oklab(r, g, b)
    return L, math.hypot(a, bb), math.degrees(math.atan2(bb, a)) % 360


def fmt(c):
    r, g, b, a = c
    rgb = ','.join(str(round(x * 255)) for x in (r, g, b))
    return f'rgb({rgb})' if a >= 0.9995 else f'rgba({rgb},{round(a, 3):g})'


# ---------- evaluation --------------------------------------------------------------------------------------------

class Fail(Exception):
    pass


NAMED = {'transparent': (0, 0, 0, 0), 'white': (1, 1, 1, 1), 'black': (0, 0, 0, 1), '#fff': (1, 1, 1, 1), '#000': (0, 0, 0, 1)}


def num(tok, pct_scale=1.0):
    tok = tok.strip()
    if tok == 'none':
        return 0.0
    if tok.endswith('%'):
        return float(tok[:-1]) / 100 * pct_scale
    if tok.endswith('deg'):
        return float(tok[:-3])
    return float(tok)


def func_args(text, name):
    """'name(...)' at the start of text -> (inner, rest)."""
    assert text.startswith(name + '(')
    depth, i = 0, len(name)
    for i in range(len(name), len(text)):
        if text[i] == '(':
            depth += 1
        elif text[i] == ')':
            depth -= 1
            if depth == 0:
                return text[len(name) + 1:i], text[i + 1:]
    raise Fail('unbalanced ' + text)


class Theme:
    def __init__(self, table, dark):
        self.vars, self.dark = table, dark

    def var(self, name, seen=()):
        if name in seen or name not in self.vars:
            raise Fail('var ' + name)
        return self.vars[name]

    def subst_vars(self, text, seen=()):
        """Replace var(--x[, fb]) with its value (recursively), for evaluating."""
        out = ''
        while 'var(' in text:
            i = text.index('var(')
            inner, rest = func_args(text[i:], 'var')
            parts = split_top(inner, ',')
            name = parts[0].strip()
            try:
                val = self.subst_vars(self.var(name, seen), seen + (name,))
            except Fail:
                if len(parts) < 2:
                    raise
                val = self.subst_vars(','.join(parts[1:]).strip(), seen)
            out += text[:i] + val
            text = rest
        return out + text

    def color(self, text):
        t = self.subst_vars(text.strip()).strip()
        low = t.lower()
        if low in NAMED:
            return NAMED[low]
        if re.fullmatch(r'#[0-9a-fA-F]{3,8}', t):
            h = t[1:]
            if len(h) in (3, 4):
                h = ''.join(c * 2 for c in h)
            vals = [int(h[i:i + 2], 16) / 255 for i in range(0, len(h), 2)]
            return tuple(vals + [1.0])[:4] if len(vals) == 3 else tuple(vals)
        if t.startswith('light-dark('):
            inner, _ = func_args(t, 'light-dark')
            a, b = split_top(inner, ',')
            return self.color(b if self.dark else a)
        if t.startswith(('rgb(', 'rgba(')):
            inner, _ = func_args(t, 'rgba' if t.startswith('rgba(') else 'rgb')
            parts = [p for p in re.split(r'[\s,/]+', inner.strip()) if p]
            r, g, b = (num(p, 255) / 255 for p in parts[:3])
            a = num(parts[3]) if len(parts) > 3 else 1.0
            return (r, g, b, a)
        if t.startswith('oklch(from '):
            inner, _ = func_args(t, 'oklch')
            m = re.fullmatch(r'from\s+(.+?)\s+calc\(l\s*([+-])\s*([\d.]+)\)\s+c\s+h', inner.strip())
            if not m:
                raise Fail('relative ' + t)
            r, g, b, a = self.color(m.group(1))
            L, C, H = rgb_to_oklch(r, g, b)
            L += float(m.group(3)) * (1 if m.group(2) == '+' else -1)
            return (*oklch_to_rgb(min(1, max(0, L)), C, H), a)
        if t.startswith('oklch('):
            inner, _ = func_args(t, 'oklch')
            main, _, alpha = inner.partition('/')
            L, C, H = main.split()
            return (*oklch_to_rgb(num(L), num(C), num(H)), num(alpha) if alpha.strip() else 1.0)
        if t.startswith('color-mix('):
            inner, _ = func_args(t, 'color-mix')
            space, c1, c2 = (p.strip() for p in split_top(inner, ','))
            (col1, p1), (col2, p2) = self.mix_part(c1), self.mix_part(c2)
            if p1 is None and p2 is None:
                p1 = p2 = 0.5
            elif p1 is None:
                p1 = 1 - p2
            elif p2 is None:
                p2 = 1 - p1
            total = p1 + p2
            return mix(col1, col2, p1 / total, space)
        raise Fail('colour ' + t)

    def mix_part(self, text):
        m = re.fullmatch(r'(.+?)\s+([\d.]+%)', text.strip())
        if m:
            return self.color(m.group(1)), num(m.group(2))
        return self.color(text), None


def mix(c1, c2, w1, space):
    """color-mix with premultiplied alpha, in oklab or srgb."""
    w2 = 1 - w1
    a = c1[3] * w1 + c2[3] * w2
    if a == 0:
        return (0, 0, 0, 0)
    to = rgb_to_oklab if 'oklab' in space else (lambda r, g, b: (r, g, b))
    back = oklab_to_rgb if 'oklab' in space else (lambda r, g, b: (r, g, b))
    p1, p2 = to(*c1[:3]), to(*c2[:3])
    comp = [(x1 * c1[3] * w1 + x2 * c2[3] * w2) / a for x1, x2 in zip(p1, p2)]
    return (*back(*comp), a)


# ---------- rewriting ---------------------------------------------------------------------------------------------

FUNCS = ('light-dark', 'color-mix', 'oklch')


def rewrite(value, theme, rgb_vars):
    """The value with every modern colour function replaced, or raise Fail."""
    out = ''
    while True:
        hits = [(value.find(f + '('), f) for f in FUNCS if value.find(f + '(') >= 0]
        # A modern function inside var(--x, fallback) still counts; only plain text before it is kept.
        if not hits:
            return out + value
        i, name = min(hits)
        inner, rest = func_args(value[i:], name)
        call = value[i:len(value) - len(rest)]
        out += value[:i]
        if name == 'light-dark':
            a, b = split_top(inner, ',')
            out += rewrite((b if theme.dark else a).strip(), theme, rgb_vars)
        elif name == 'color-mix':
            # A theme colour faded over transparent keeps following the theme through its -rgb channels:
            # `var(--x) 16%` -> rgba(var(--x-rgb),.16); `var(--x) calc(var(--o) * 100%)` -> rgba(var(--x-rgb),var(--o)).
            m = re.fullmatch(r'in\s+\w+\s*,\s*var\((--[\w-]+)\)\s+(?:([\d.]+)%|calc\((var\(--[\w-]+(?:,\s*[\d.]+)?\))\s*\*\s*100%\))\s*,\s*transparent', inner.strip())
            if m and m.group(1) + '-rgb' in rgb_vars:
                alpha = f'{float(m.group(2)) / 100:g}' if m.group(2) else m.group(3)
                out += f'rgba(var({m.group(1)}-rgb),{alpha})'
            else:
                out += fmt(theme.color(call))
        else:
            out += fmt(theme.color(call))
        value = rest


def has_modern(v):
    return any(f in v for f in MODERN)


def dark_selector(sel):
    parts = []
    for s in split_top(sel, ','):
        s = s.strip()
        if s in (':root', ':host', '[data-bs-theme=light]', '[data-theme=light]'):
            parts.append(DARK)
        elif DARK in s or '[data-theme=dark]' in s:
            parts.append(s)
        else:
            parts.append(f'{DARK} {s}')
    return ','.join(dict.fromkeys(parts))


def is_dark_rule(sel):
    return any(DARK in s or '[data-theme=dark]' in s for s in split_top(sel, ','))


def build_tables(nodes):
    """Custom properties as the light and dark themes see them on :root."""
    light, dark_only = {}, {}

    def walk(ns, top):
        for n in ns:
            if n[0] == 'at':
                continue   # media-specific values (print, prefers-*) are not the base theme
            if n[0] != 'rule':
                continue
            sels = [s.strip() for s in split_top(n[1], ',')]
            for prop, val in n[2]:
                if not prop.startswith('--'):
                    continue
                if any(s in (':root', ':host') for s in sels):
                    light[prop] = val.replace('!important', '').strip()
                elif any(s in (DARK, '[data-theme=dark]') for s in sels):
                    dark_only[prop] = val.replace('!important', '').strip()
    walk(nodes, True)
    return light, {**light, **dark_only}


def emit(nodes, light, dark, rgb_vars, stats):
    out = []
    for n in nodes:
        if n[0] == 'at':
            inner = emit(n[2], light, dark, rgb_vars, stats)
            if inner:
                out.append(f'{n[1]}{{{inner}}}')
            continue
        if n[0] != 'rule':
            continue
        sel, decls = n[1], n[2]
        dark_rule = is_dark_rule(sel)
        # Variables the rule sets for itself (e.g. a list-group variant colour) count when working out its values.
        local = {p: v.replace('!important', '').strip() for p, v in decls if p.startswith('--')}
        light_t, dark_t = Theme({**light.vars, **local}, False), Theme({**dark.vars, **local}, True)
        base, darker = [], []
        for prop, val in decls:
            if not has_modern(val):
                continue
            important = '!important' in val
            v = val.replace('!important', '').strip()
            suffix = '!important' if important else ''
            try:
                lv = rewrite(v, dark_t if dark_rule else light_t, rgb_vars)
                base.append(f'{prop}:{lv}{suffix}')
                stats['ok'] += 1
            except (Fail, ValueError, IndexError) as e:
                stats['skipped'].append(f'{sel[:50]} {{ {prop}: {v[:70]} }}  ({e})')
                continue
            if not dark_rule:
                try:
                    dv = rewrite(v, dark_t, rgb_vars)
                    if dv != lv:
                        darker.append(f'{prop}:{dv}{suffix}')
                except (Fail, ValueError, IndexError):
                    pass
        if base:
            out.append(f'{sel}{{{";".join(base)}}}')
        if darker:
            out.append(f'{dark_selector(sel)}{{{";".join(darker)}}}')
    return '\n'.join(out)


def main():
    css = strip_comments(open(SRC, encoding='utf-8').read())
    version = re.search(r'Tabler v([\d.]+)', open(SRC, encoding='utf-8').read(400))
    nodes = parse(css)
    light, dark = build_tables(nodes)
    rgb_vars = {k for k in light if k.endswith('-rgb')}
    stats = {'ok': 0, 'skipped': []}
    body = emit(nodes, Theme(light, False), Theme(dark, True), rgb_vars, stats)
    header = (f'/* Generated by scripts/tabler-compat-css.py from tabler.min.css'
              f'{" v" + version.group(1) if version else ""}: do not edit by hand.\n'
              ' * Colour fallbacks for Safari before 15.4 (e.g. iOS 14 iPads), which cannot read oklch(), color-mix()\n'
              ' * or light-dark(). Browsers that can read oklch() skip all of this. */\n')
    with open(OUT, 'w', encoding='utf-8') as f:
        f.write(header + '@supports not (color: oklch(0% 0 0)){\n' + body + '\n}\n')
    print(f'{OUT}: {stats["ok"]} declarations, {len(stats["skipped"])} left out')
    for s in stats['skipped']:
        print('  left out:', s, file=sys.stderr)


if __name__ == '__main__':
    main()
