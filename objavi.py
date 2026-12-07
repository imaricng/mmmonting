# Objava stranice na https://mm-monting.moding.hr (Cloudflare KV, Worker iz wwwagency).
# Suho: PYTHONIOENCODING=utf-8 /c/Projekti/wwwagency/.venv/Scripts/python.exe -X utf8 objavi.py
# Objava: isto + --live. Prije objave sprema trenutnu verziju u materijali/demo-backup-*.html.
import sys, time, pathlib, re
from urllib.parse import quote
import httpx

AG = pathlib.Path("C:/Projekti/wwwagency")
SITE = pathlib.Path("C:/Projekti/mm-monting/site")
env = dict(
    l.split("=", 1)
    for l in (AG / ".env").read_text(encoding="utf-8").splitlines()
    if "=" in l and not l.lstrip().startswith("#")
)
tok, acc, ns = (
    env[k].strip().strip('"')
    for k in ("CLOUDFLARE_API_TOKEN", "CLOUDFLARE_ACCOUNT_ID", "CLOUDFLARE_KV_NAMESPACE_ID")
)
base = f"https://api.cloudflare.com/client/v4/accounts/{acc}/storage/kv/namespaces/{ns}"
http = httpx.Client(timeout=60, headers={"Authorization": f"Bearer {tok}"})
SLUG, CAT = "mm-monting", "mmmonting"
live = "--live" in sys.argv


def keys(prefix):
    r = http.get(base + "/keys", params={"prefix": prefix, "limit": 1000})
    r.raise_for_status()
    return r.json()["result"]


def get(k):
    r = http.get(f"{base}/values/{quote(k, safe='')}")
    return r.content if r.status_code == 200 else None


def put(k, body, exp=None):
    params = {"expiration": exp} if exp else {}
    r = http.put(
        f"{base}/values/{quote(k, safe='')}",
        params=params,
        content=body,
        headers={"Content-Type": "application/octet-stream"},
    )
    d = r.json()
    assert r.status_code == 200 and d.get("success"), (k, r.status_code, d.get("errors"))


cur = keys(SLUG + "/")
print(
    "trenutni ključevi:",
    [(k["name"], k.get("expiration") and time.strftime("%Y-%m-%d", time.gmtime(k["expiration"]))) for k in cur],
)
print("_preusmjeri:", get("_preusmjeri/" + SLUG))
print("postojeći _assets/" + CAT + ":", [k["name"] for k in keys(f"_assets/{CAT}/")])

# Ako se dodaju vlastite fotografije u site/assets/radovi/, mapiraj ih ovdje (kao kod baki-gradnja).
MAP: dict[str, str] = {
    "logo.webp": "d10",
    "hero.webp": "hero",
    "ref-ventilirana.webp": "d1",
    "ref-staklena.webp": "d2",
    "ref-stolarija-ograde.webp": "d3",
    "ref-etics-rolete.webp": "d4",
    "gradiliste-zagreb-1.webp": "d11",
    "gradiliste-zagreb-2.webp": "d12",
    "gradiliste-krizevci.webp": "d13",
    "kuca-1.webp": "d14",
    "kuca-2.webp": "d15",
    "kuca-3.webp": "d16",
    "kuca-4.webp": "d17",
    "stolarija-1.webp": "d5",
    "stolarija-2.webp": "d6",
    "stolarija-3.webp": "d7",
    "stolarija-4.webp": "d8",
}

html = (SITE / "index.html").read_text(encoding="utf-8")
for f, slot in MAP.items():
    html = html.replace(f"assets/radovi/{f}", f"assets/{CAT}/{slot}.webp")
left = re.findall(r'assets/radovi/[^"\s,]+', html)
assert not left, f"Nemapirane slike u assets/radovi/: {left}"

if not live:
    print("SUHO: ništa nije objavljeno. Za objavu dodaj --live.")
    sys.exit()

old = get(SLUG + "/index.html")
bk = pathlib.Path("C:/Projekti/mm-monting/materijali") / f"demo-backup-{time.strftime('%Y%m%d-%H%M')}.html"
bk.parent.mkdir(exist_ok=True)
bk.write_bytes(old or b"")
print("backup:", bk, len(old or b""))

for f, slot in MAP.items():
    put(f"_assets/{CAT}/{slot}.webp", (SITE / "assets/radovi" / f).read_bytes())
    print("slika", slot, "<-", f)

exp = None  # produkcija: bez roka isteka
put(SLUG + "/index.html", html.encode("utf-8"), exp)
print("index.html objavljen (bez roka isteka)")
