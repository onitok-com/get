# onitok-com/get

- Kanonicznym SSOT repozytorium jest `ssot/project.ssot.json` (`wellmanifest/project-ssot`).
- Pobieranie paczek `.deb` (`onitok-infra`) MUSI być dostępne wyłącznie po uwierzytelnieniu PersonAuth (sesja OIDC+PKCE lub aktywny token Bearer powiązany z kontem PersonAuth).
- Pliki `.deb` są przechowywane poza webrootem (`/var/www/vhosts/onitok.com/onitok-get-private/releases/`).
- Przed publikacją uruchom `make validate && make test`.
