#!/usr/bin/env python3
"""
Builds the static TTMed website into ../../website from page bodies in ./pages.

Each page file starts with a front-matter block:
    ---
    title: Page title
    description: Meta description
    nav: features            (which nav item is current; optional)
    ---
followed by the HTML body (the <main> content). {{icon:name}} inserts an SVG icon.
Run:  python3 tools/website/build.py
"""
import pathlib, re, hashlib, json, datetime

ROOT = pathlib.Path(__file__).resolve().parent
OUT = ROOT.parent.parent / "website"

# Contact numbers: the first is the main line, used on single "Call" buttons.
PHONES = [("(868) 289-0096", "+18682890096"), ("(868) 610-1347", "+18686101347")]
PHONE_DISPLAY, PHONE_TEL = PHONES[0]

def phone_links(sep: str = " or ", cls: str = "") -> str:
    c = f' class="{cls}"' if cls else ""
    return sep.join(f'<a{c} href="tel:{tel}">{shown}</a>' for shown, tel in PHONES)

PHONES_TEXT = " or ".join(shown for shown, _ in PHONES)

ICONS = {
    "queue": '<path d="M3 6h18M3 12h18M3 18h12"/>',
    "calendar": '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    "nurse": '<path d="M12 21s-7-4.5-7-11a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 6.5-7 11-7 11z"/><path d="M12 9v5M9.5 11.5h5"/>',
    "stethoscope": '<path d="M6 3v6a4 4 0 0 0 8 0V3"/><path d="M10 13v3a5 5 0 0 0 10 0v-2"/><circle cx="20" cy="12" r="2"/>',
    "pill": '<rect x="3" y="9" width="18" height="6" rx="3" transform="rotate(-45 12 12)"/><path d="M9.5 9.5l5 5"/>',
    "flask": '<path d="M9 3h6M10 3v6L4.5 18.5A2 2 0 0 0 6.2 21.5h11.6a2 2 0 0 0 1.7-3L14 9V3"/><path d="M7 15h10"/>',
    "folder": '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
    "syringe": '<path d="M18 2l4 4M17 7l-9.5 9.5L5 19l-2 2M7.5 16.5L5 14l9.5-9.5 4 4M11 9l2 2M8 12l2 2"/>',
    "card": '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
    "box": '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8M12 13v8"/>',
    "chart": '<path d="M4 20V10M10 20V4M16 20v-6M22 20H2"/>',
    "building": '<rect x="4" y="3" width="16" height="18" rx="1"/><path d="M9 7h1M14 7h1M9 11h1M14 11h1M9 15h1M14 15h1M10 21v-3h4v3"/>',
    "doc": '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 13h8M8 17h6"/>',
    "shield": '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
    "lock": '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
    "key": '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M17 6l3 3"/>',
    "users": '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><circle cx="17" cy="9" r="2.5"/><path d="M16 14.5a5 5 0 0 1 5.5 5"/>',
    "audit": '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 12h6M9 16h4"/>',
    "growth": '<path d="M3 20l6-6 4 4 8-9"/><path d="M15 9h6v6"/>',
    "layers": '<path d="M12 3l9 5-9 5-9-5 9-5z"/><path d="M3 13l9 5 9-5"/>',
    "tv": '<rect x="3" y="5" width="18" height="12" rx="2"/><path d="M8 21h8M12 17v4"/>',
    "qr": '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3M21 14v7h-4M14 21h1"/>',
    "phone": '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>',
    "check": '<path d="M5 12l5 5L20 7"/>',
    "arrow": '<path d="M5 12h14M13 6l6 6-6 6"/>',
    "cloud": '<path d="M7 18a5 5 0 1 1 .9-9.9A6 6 0 0 1 19 10a4 4 0 0 1 0 8z"/>',
    "map": '<path d="M12 21s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12z"/><circle cx="12" cy="9" r="2.5"/>',
    "signature": '<path d="M3 17c3-1 4-8 7-8 2 0 0 7 3 7 2 0 3-3 5-3M3 21h18"/>',
    "backup": '<path d="M4 7c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3z"/><path d="M4 7v10c0 1.7 3.6 3 8 3s8-1.3 8-3V7M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
    "menu": '<path d="M3 6h18M3 12h18M3 18h18"/>',
}

def icon(name: str) -> str:
    return ('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" '
            'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ICONS[name] + '</svg>')

# The TTMed logo (resources/brand/README.md). A light-text version is swapped in for dark mode.
LOGO = ('<picture><source srcset="assets/ttmed-wordmark-dark.svg" media="(prefers-color-scheme: dark)">'
        '<img src="assets/ttmed-wordmark.svg" alt="TTMed" width="137" height="40"></picture>')
LOGO_DARK = '<img src="assets/ttmed-wordmark-dark.svg" alt="TTMed" width="137" height="40">'

# The public address of the site, used for canonical links, sitemap.xml and robots.txt.
SITE = "https://ttmed.app"
# Pages kept out of search results and the sitemap.
NOINDEX = {"thank-you.html"}
PRIORITY = {"index.html": "1.0", "free-trial.html": "0.9", "demo.html": "0.9", "contact.html": "0.9",
            "features.html": "0.8", "specialties.html": "0.8"}
DATES = ROOT / "sitemap-dates.json"   # page -> content hash and the date it last changed

# Where the free-trial and demo forms are sent (the Laravel app on the platform address).
PLATFORM = "https://platform.ttmed.app"

FLAG = ('<svg class="flag" viewBox="0 0 30 18" aria-hidden="true"><rect width="30" height="18" fill="#ce1126"/>'
        '<path d="M0 0h5l25 18h-5z" fill="#fff"/><path d="M1.6 0h4.3L30 17.2V18h-2.7z" fill="#000"/></svg>')

NAV = [("index.html", "home", "Home"), ("features.html", "features", "Features"),
       ("specialties.html", "specialties", "Specialty modules"), ("trinidad-tobago.html", "tt", "Built for T&amp;T"),
       ("security.html", "security", "Security")]

def header(current: str) -> str:
    items = "".join(
        f'<li><a href="{href}"{" aria-current=\"page\"" if key == current else ""}>{label}</a></li>' for href, key, label in NAV)
    return f'''<a class="skip" href="#main">Skip to content</a>
<header class="site-header">
  <div class="wrap header-row">
    <a class="logo" href="index.html" aria-label="TTMed home">{LOGO}</a>
    <button class="nav-toggle" type="button" aria-controls="site-nav" aria-expanded="false" aria-label="Open menu">{icon("menu")}</button>
    <nav id="site-nav" aria-label="Main">
      <ul>{items}<li><a href="contact.html"{" aria-current=\"page\"" if current == "contact" else ""}>Contact</a></li><li><a class="btn" href="free-trial.html"{" aria-current=\"page\"" if current == "trial" else ""}>Start free trial</a></li></ul>
    </nav>
  </div>
</header>'''

FOOTER = f'''<footer class="site-footer">
  <div class="wrap">
    <div class="footer-grid">
      <div>
        <a class="logo" href="index.html" aria-label="TTMed home">{LOGO_DARK}</a>
        <p>Practice management and clinical records for medical centres in Trinidad and Tobago.</p>
        <p>{phone_links("<br>")}</p>
      </div>
      <div>
        <h4>Product</h4>
        <ul>
          <li><a href="features.html">Features</a></li>
          <li><a href="specialties.html">Specialty modules</a></li>
          <li><a href="security.html">Security &amp; privacy</a></li>
        </ul>
      </div>
      <div>
        <h4>Why TTMed</h4>
        <ul>
          <li><a href="trinidad-tobago.html">Built for T&amp;T</a></li>
          <li><a href="features.html#billing">Insurance &amp; billing</a></li>
          <li><a href="features.html#branches">Multi-branch centres</a></li>
        </ul>
      </div>
      <div>
        <h4>Get started</h4>
        <ul>
          <li><a href="free-trial.html">Free trial</a></li>
          <li><a href="demo.html">Book a demo</a></li>
          <li><a href="contact.html">Pricing</a></li>
          <li><a href="contact.html#faq">FAQ</a></li>
        </ul>
      </div>
    </div>
    <div class="footer-bottom">
      <span>&copy; <span id="year">2026</span> TTMed. All rights reserved.</span>
      <span>{FLAG}Made for Trinidad and Tobago</span>
    </div>
  </div>
</footer>'''

CTA = f'''<section class="section"><div class="wrap">
  <div class="cta">
    <div>
      <h2>See TTMed running in your centre's workflow.</h2>
      <p>Pricing depends on the number of branches, doctors and modules you need. Call us for a quote and a walkthrough with your own team.</p>
    </div>
    <div>
      <span class="phone-label">Call for pricing &amp; a demo</span>
      {phone_links("", "phone")}
      <div class="btn-row mt"><a class="btn btn-light" href="free-trial.html">Start a free trial {icon("arrow")}</a><a class="btn btn-outline-light" href="demo.html">Book a demo</a></div>
    </div>
  </div>
</div></section>'''


import html as _html, json as _json

SPECIALTY_GROUPS = [
    ("Primary &amp; family care", ["general_practice", "family_medicine", "internal_medicine", "geriatrics", "community_medicine", "occupational_medicine"]),
    ("Women's &amp; children's health", ["obgyn", "paediatrics", "neonatology"]),
    ("Medical specialties", ["cardiology", "endocrinology", "nephrology", "pulmonology", "gastroenterology", "rheumatology", "haematology", "infectious_diseases", "neurology", "oncology", "dermatology", "psychiatry"]),
    ("Surgical specialties", ["general_surgery", "orthopaedics", "plastics", "vascular", "urology", "ent", "ophthalmology", "oral_maxillofacial"]),
    ("Acute care, diagnostics &amp; rehabilitation", ["emergency", "anaesthesiology", "radiology", "pathology", "rehabilitation", "sports_medicine"]),
]

OBGYN_DETAIL = [
    ("Pregnancy", ["Antenatal booking with dating, booking bloods and risk factors", "EDD from LMP, adjusted for cycle length", "Antenatal visits with gestation calculated automatically", "Fundal height plotted against gestation", "Blood pressure and proteinuria flagged for pre-eclampsia", "Postnatal check with Edinburgh depression score"]),
    ("Ultrasound", ["Obstetric scans: dating, nuchal, anatomy, growth, biophysical profile, cervical length and Doppler", "Estimated fetal weight (Hadlock) and EDD from the scan", "Pelvic scans recorded as external (transabdominal) or internal (transvaginal), with chaperone", "Fibroids by FIGO type, ovarian volumes and follicle tracking", "Adnexal lesions with O-RADS risk category and management guidance", "IUD position confirmed or flagged"]),
    ("Gynaecology", ["Contraception with UKMEC category and counselling record", "IUD and implant insertion: device, lot number, consent and chaperone", "Next DMPA injection date calculated", "Cervical screening: HPV, Bethesda cytology and colposcopy", "Gynaecological procedures", "Obstetric and menstrual history (G/P summary)"]),
]

def specialties_html() -> str:
    data = _json.loads((ROOT / "specialties.json").read_text(encoding="utf-8"))
    used = [k for _, keys in SPECIALTY_GROUPS for k in keys]
    missing = set(data) - set(used)
    assert not missing, f"specialties not placed in a group: {missing}"
    out = []
    for title, keys in SPECIALTY_GROUPS:
        cards = []
        for k in keys:
            m = data[k]
            pills = "".join(f'<span class="pill">{_html.escape(f)}</span>' for f in m["forms"])
            charts = (f'<p class="charts"><strong>Charts:</strong> {_html.escape(", ".join(m["charts"]))}</p>') if m["charts"] else ""
            if k == "obgyn":
                cols = "".join(f'<div><h4>{h}</h4><ul class="checks tight">' + "".join(f"<li>{_html.escape(i)}</li>" for i in items) + "</ul></div>" for h, items in OBGYN_DETAIL)
                cards.append(f'<article class="spec featured" id="{k}"><span class="eyebrow">Our most detailed module</span><h3>{_html.escape(m["name"])}</h3><p>{_html.escape(m["desc"])}</p><div class="cols">{cols}</div>{charts}<div class="pills">{pills}</div></article>')
            else:
                cards.append(f'<article class="spec" id="{k}"><h3>{_html.escape(m["name"])}</h3><p>{_html.escape(m["desc"])}</p><div class="pills">{pills}</div>{charts}</article>')
        out.append(f'<section class="spec-group"><h2>{title}</h2><div class="grid g3">{"".join(cards)}</div></section>')
    return "\n".join(out)

def canonical(name: str) -> str:
    return SITE + "/" if name == "index.html" else f"{SITE}/{name}"

def render(path: pathlib.Path) -> str:
    raw = path.read_text(encoding="utf-8")
    m = re.match(r"---\n(.*?)\n---\n(.*)", raw, re.S)
    meta = dict(line.split(": ", 1) for line in m.group(1).splitlines())
    body = m.group(2)
    body = re.sub(r"\{\{icon:(\w+)\}\}", lambda mm: icon(mm.group(1)), body)
    if "{{specialties}}" in body:
        body = body.replace("{{specialties}}", specialties_html())
    body = body.replace("{{cta}}", CTA).replace("{{phones}}", phone_links()).replace("{{phones_big}}", phone_links("", "phone")).replace("{{phones_text}}", PHONES_TEXT).replace("{{phone}}", PHONE_DISPLAY).replace("{{tel}}", PHONE_TEL).replace("{{platform}}", PLATFORM)
    meta["description"] = meta["description"].replace("{{phones_text}}", PHONES_TEXT)
    title = meta["title"]
    html = f'''<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{title}</title>
<meta name="description" content="{meta["description"]}">
<meta property="og:title" content="{title}">
<meta property="og:description" content="{meta["description"]}">
<meta property="og:type" content="website">
<link rel="canonical" href="{canonical(path.name)}">
{'<meta name="robots" content="noindex">' if path.name in NOINDEX else ''}
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/site.css">
</head>
<body>
{header(meta.get("nav", ""))}
<main id="main">
{body.strip()}
</main>
{FOOTER}
<script src="assets/site.js"></script>
</body>
</html>
'''
    assert ' style="' not in html, f"{path.name}: inline style attributes are blocked by the site CSP"
    (OUT / path.name).write_text(html, encoding="utf-8")
    print("built", path.name)
    return html

def write_sitemap(pages: dict) -> None:
    """sitemap.xml and robots.txt, rebuilt on every run so they always match the pages.

    A page's <lastmod> only moves when its content changes (compared by hash), so Google
    sees real updates rather than every page "changing" each time the site is rebuilt.
    Pages that were removed drop out; new pages are added with today's date.
    """
    old = json.loads(DATES.read_text(encoding="utf-8")) if DATES.exists() else {}
    today = datetime.date.today().isoformat()
    dates = {}
    for name, html in sorted(pages.items()):
        if name in NOINDEX:
            continue
        digest = hashlib.sha256(html.encode("utf-8")).hexdigest()
        prev = old.get(name)
        dates[name] = {"hash": digest, "lastmod": prev["lastmod"] if prev and prev["hash"] == digest else today}
    DATES.write_text(json.dumps(dates, indent=2) + "\n", encoding="utf-8")

    order = sorted(dates, key=lambda n: (-float(PRIORITY.get(n, "0.7")), n))
    urls = "".join(
        f"  <url>\n    <loc>{canonical(n)}</loc>\n    <lastmod>{dates[n]['lastmod']}</lastmod>\n"
        f"    <priority>{PRIORITY.get(n, '0.7')}</priority>\n  </url>\n" for n in order)
    (OUT / "sitemap.xml").write_text(
        '<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n'
        + urls + "</urlset>\n", encoding="utf-8")
    disallow = "".join(f"Disallow: /{n}\n" for n in sorted(NOINDEX))
    (OUT / "robots.txt").write_text(f"User-agent: *\nAllow: /\n{disallow}\nSitemap: {SITE}/sitemap.xml\n", encoding="utf-8")
    print(f"built sitemap.xml ({len(dates)} pages) and robots.txt")

if __name__ == "__main__":
    built = {p.name: render(p) for p in sorted((ROOT / "pages").glob("*.html"))}
    write_sitemap(built)
