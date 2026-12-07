# MM Monting – web stranica

Prava stranica klijenta **MM MONTING d.o.o.** (Erdovec, OIB `42805450790`). Izvor je demo agencije Moding (`mm-monting.moding.hr`, kategorija slika `zavrsni_radovi`), izvezen 3. 12. 2026. nakon što je klijent iskazao interes za izradu weba. Od tada se stranica uređuje **samo ovdje**: izmjene predložaka u sustavu demoa (`wwwagency`) na nju ne utječu, a slug `mm-monting` je zaštićen u `lifecycle.protected_slugs`.

## Produkcija: https://mm-monting.moding.hr

- Objava izmjena: `objavi.py` (upute na vrhu datoteke; prvo suho, zatim `--live`, objavljuje bez roka isteka).

## Struktura

- `site/` – korijen weba (`index.html` i `assets/`).
- `site/assets/zavrsni_radovi/` – početne slike iz dema (`hero.webp`, `d1.webp`–`d3.webp`).
- `materijali/` – sigurnosne kopije dema i izvorni materijali klijenta (izvan gita i izvan hostinga).

## Sljedeći koraci (preinake za produkciju)

- Ukloniti agencijske/demo elemente (napomena „Prijedlog dizajna – Moding”, blok/gumb „Zanima me…”, brojač posjeta `dashboard.moding.hr/javno/posjet`, „– prijedlog dizajna” iz naslova).
- Ugraditi stvarne podatke klijenta (telefon, e-mail, puni podaci iz Sudskog registra, fotografije radova bez EXIF-a, tekstovi usluga, kontakt obrazac).
- Dodati SEO pripremu (JSON-LD, Open Graph, favicon, `robots.txt`, `sitemap.xml`, `404.html`, `privatnost.html`).
