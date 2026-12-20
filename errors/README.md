# Katalog błędów `onitok-com/get`

| Kod | Przyczyna | Rozwiązanie |
| --- | --- | --- |
| `401` | Brak sesji PersonAuth lub ważnego tokenu Bearer | Zaloguj się przez `https://get.onitok.com/api.php?op=auth/login` |
| `400` | Nieprawidłowa nazwa pliku `.deb` (path traversal) | Użyj dokładnej nazwy z listy wydań |
| `404` | Brak pliku `.deb` w `releases_dir` | Uruchom `make publish` lub skopiuj artefakt z `onitok-com/local-box` |
| `502` | Błąd połączenia z `personauth.com` | Sprawdź konfigurację klienta `get-onitok-com` w `personauth.config.php` |
