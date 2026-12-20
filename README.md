# onitok-com/get (`https://get.onitok.com/`)

Portal dystrybucji infrastruktury Onitok (`.deb`) wyłącznie dla zalogowanych użytkowników **PersonAuth** (`get-onitok-com`, OIDC + PKCE S256).

## Funkcje

- **Dostęp wyłącznie dla zalogowanych:** niezalogowany użytkownik widzi bramkę logowania PersonAuth; endpointy `releases`, `download`, `tokens/*`, `downloads` zwracają `HTTP 401`.
- **Paczka `onitok-infra_<version>_all.deb`:** instaluje `/opt/onitok/local-box` (z limitami `low-ram-v1`), zero-dependency CLI `/usr/local/bin/onitok` oraz jednostki `wellmanifest/hostguard` + `systemd-oomd`.
- **Jednorazowe / czasowe tokeny CLI (`Bearer`):** zalogowany administrator może wygenerować 15-minutowy token do pobrania `.deb` przez `curl` na serwerze docelowym, z pełnym audytem pobrań w SQLite.
- **Separacja artefaktów:** pliki `.deb` leżą poza webrootem (`onitok-get-private/releases/`).

## Testy i wdrożenie

```bash
make validate   # walidacja ssot/project.ssot.json oraz składni PHP
make test       # testy jednostkowe i HTTP (401 unauth, traversal, OIDC cookie, Bearer token, audyt)
make publish    # buduje .deb z local-box, wysyła do private/releases i publikuje na get.onitok.com
```

- [Dokumentacja (`docs/README.md`)](docs/README.md)
- [Katalog błędów (`errors/README.md`)](errors/README.md)
- [SSOT projektu (`ssot/project.ssot.json`)](ssot/project.ssot.json)
