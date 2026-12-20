<?php
// SPDX-License-Identifier: Apache-2.0
declare(strict_types=1);

namespace Onitok\Get;

/**
 * HTML renderer for get.onitok.com (auth-gated .deb infrastructure portal).
 */
final class GetRenderer
{
    public static function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function render(?array $actor, string $csrf, array $cfg, array $releasesData, array $tokens, array $downloads): string
    {
        $isAuth = $actor !== null;
        $email = $isAuth ? self::h((string)$actor['email']) : '';
        $loginHref = '/api.php?op=auth/login';
        $baseUrl = self::h((string)$cfg['base_url']);

        $authBar = $isAuth
            ? '<span class="user-pill">' . $email . '</span> <button id="logoutBtn" class="btn btn-ghost btn-sm" type="button">Wyloguj</button>'
            : '<a class="btn btn-primary btn-sm" href="' . self::h($loginHref) . '">Zaloguj przez PersonAuth</a>';

        if (!$isAuth) {
            $mainHtml = <<<HTML
      <div class="hero">
        <div class="pill">PersonAuth OIDC + PKCE &bull; Dostęp wyłącznie dla zalogowanych</div>
        <h1>Pobierz infrastrukturę <span class="acc">Onitok (.deb)</span></h1>
        <p class="lead">Pakiet instalacyjny <code>onitok-infra_*.deb</code> zawiera stos produkcyjny <strong>Local Box</strong> (Caddy, PersonAuth, SubAuth, Lockerless z limitami RAM/CPU), operatora CLI <code>onitok</code> oraz ochronę <strong>wellmanifest/hostguard + systemd-oomd</strong>. Pobieranie na PC i serwery wymaga zalogowania.</p>
        <div class="actions">
          <a class="btn btn-primary" href="{$loginHref}">Zaloguj się przez PersonAuth (e-mail OTP) &rarr;</a>
          <a class="btn btn-ghost" href="https://user.onitok.com/">Panel klienta (zamówienia)</a>
          <a class="btn btn-ghost" href="https://docs.onitok.com/">Dokumentacja IT</a>
        </div>
      </div>
      <div class="grid-2">
        <div class="card">
          <h2>Co instaluje paczka <code>.deb</code>?</h2>
          <ul>
            <li><code>/opt/onitok/local-box/</code> &mdash; produkcyjny stos Docker Compose z limitami <code>low-ram-v1</code></li>
            <li><code>/usr/local/bin/onitok</code> &mdash; CLI bez zależności zewnętrznych (<code>init</code>, <code>doctor</code>, <code>hostguard</code>, <code>tenant</code>, <code>cert</code>)</li>
            <li><code>/etc/systemd/system/onitok-local-box.service</code> &mdash; automatyczny start po restarcie serwera</li>
            <li><code>onitok-hostguard.timer</code> + <code>systemd-oomd</code> &mdash; ochrona przed zawieszeniem hosta (swap 70%, PSI 60%)</li>
          </ul>
        </div>
        <div class="card">
          <h2>Jak pobrać na serwer?</h2>
          <p class="sub">Po zalogowaniu przez PersonAuth otrzymasz bezpośredni przycisk pobierania <code>.deb</code> na swój PC oraz jednorazowy/czasowy token Bearer do pobrania pakietu komendą <code>curl</code> bezpośrednio na docelowym serwerze Debian/Ubuntu.</p>
          <a class="btn btn-primary" href="{$loginHref}">Odblokuj pobieranie .deb &rarr;</a>
        </div>
      </div>
HTML;
        } else {
            $releases = $releasesData['releases'] ?? [];
            $relRows = '';
            $latestFile = '';
            $latestSha = '';
            foreach ($releases as $rel) {
                $fn = (string)$rel['filename'];
                if ($latestFile === '') {
                    $latestFile = $fn;
                    $latestSha = (string)$rel['sha256'];
                }
                $sizeKb = number_format(((int)$rel['size_bytes']) / 1024, 1, '.', ' ');
                $dlUrl = '/api.php?op=download&file=' . rawurlencode($fn);
                $relRows .= '<tr>'
                    . '<td><strong>' . self::h((string)$rel['version']) . '</strong></td>'
                    . '<td><code>' . self::h($fn) . '</code></td>'
                    . '<td>' . self::h($sizeKb) . ' KB</td>'
                    . '<td class="mono">' . self::h(substr((string)$rel['sha256'], 0, 16)) . '…</td>'
                    . '<td><a class="btn btn-primary btn-sm" href="' . self::h($dlUrl) . '">Pobierz .deb</a></td>'
                    . '</tr>';
            }
            if ($relRows === '') {
                $relRows = '<tr><td colspan="5">Brak opublikowanych paczek w katalogu releases.</td></tr>';
            }

            $tokRows = '';
            foreach ($tokens as $tok) {
                $active = !empty($tok['active']);
                $statusBadge = $active ? '<span class="badge ok">aktywny</span>' : '<span class="badge off">nieaktywny</span>';
                $revokeBtn = $active
                    ? '<button class="btn btn-ghost btn-sm revoke-btn" data-id="' . self::h((string)$tok['id']) . '" type="button">Unieważnij</button>'
                    : '';
                $tokRows .= '<tr>'
                    . '<td><code>' . self::h((string)$tok['token_prefix']) . '</code></td>'
                    . '<td>' . self::h((string)($tok['label'] ?: 'serwer')) . '</td>'
                    . '<td>' . $statusBadge . '</td>'
                    . '<td>' . self::h((string)$tok['expires_at_iso']) . '</td>'
                    . '<td>' . $revokeBtn . '</td>'
                    . '</tr>';
            }
            if ($tokRows === '') {
                $tokRows = '<tr><td colspan="5">Brak wygenerowanych tokenów serwerowych.</td></tr>';
            }

            $dlRows = '';
            foreach ($downloads as $dl) {
                $dlRows .= '<tr>'
                    . '<td><code>' . self::h((string)$dl['filename']) . '</code></td>'
                    . '<td>' . self::h((string)$dl['via']) . '</td>'
                    . '<td>' . self::h((string)$dl['created_at']) . '</td>'
                    . '</tr>';
            }
            if ($dlRows === '') {
                $dlRows = '<tr><td colspan="3">Brak zapisanych pobrań dla tego konta.</td></tr>';
            }

            $fnEsc = self::h($latestFile !== '' ? $latestFile : 'onitok-infra_0.2.0_all.deb');
            $shaEsc = self::h($latestSha);

            $mainHtml = <<<HTML
      <div class="hero">
        <div class="pill">Zalogowano jako {$email} &bull; Dostęp aktywny</div>
        <h1>Pobierz i uruchom <span class="acc">Onitok Local Box</span></h1>
        <p class="lead">Pobierz paczkę <code>.deb</code> na swój komputer lub wygeneruj 15-minutowy token Bearer, aby zainstalować stos bezpośrednio na swoim serwerze Linux (Debian / Ubuntu).</p>
      </div>

      <div class="card" style="margin-bottom:18px;">
        <h2>1. Pakiety instalacyjne (<code>.deb</code>)</h2>
        <table>
          <thead><tr><th>Wersja</th><th>Plik</th><th>Rozmiar</th><th>SHA-256</th><th>Akcja</th></tr></thead>
          <tbody>{$relRows}</tbody>
        </table>
      </div>

      <div class="grid-2" style="margin-bottom:18px;">
        <div class="card">
          <h2>2. Token CLI do instalacji na serwerze (15 min)</h2>
          <p class="sub">Wygeneruj tymczasowy token Bearer do pobrania paczki przez <code>curl</code> na serwerze bez przeglądarki.</p>
          <div style="display:flex;gap:8px;margin-bottom:12px;">
            <input id="tokLabel" type="text" placeholder="Nazwa serwera (np. srv-waw-01)" maxlength="80" />
            <button id="createTokBtn" class="btn btn-primary" type="button">Generuj token</button>
          </div>
          <pre id="tokOutput" class="codebox">Kliknij „Generuj token”, aby otrzymać jednorazową komendę instalacji dla serwera.</pre>
          <table style="margin-top:12px;">
            <thead><tr><th>Prefix</th><th>Etykieta</th><th>Status</th><th>Wygasa</th><th></th></tr></thead>
            <tbody>{$tokRows}</tbody>
          </table>
        </div>

        <div class="card">
          <h2>3. Uruchomienie na własnym serwerze</h2>
          <pre class="codebox"># Weryfikacja sumy SHA-256 (opcjonalnie):
# sha256: {$shaEsc}

sudo apt-get update
sudo apt-get install -y ./{$fnEsc}

sudo onitok init --dir /opt/onitok/local-box \
  --domain onitok.internal --tenant firma-xyz
sudo onitok doctor --dir /opt/onitok/local-box
sudo systemctl enable --now onitok-local-box.service onitok-hostguard.timer</pre>
          <h3 style="margin-top:16px;">Ostatnie pobrania (audyt)</h3>
          <table>
            <thead><tr><th>Plik</th><th>Kanał</th><th>Czas (UTC)</th></tr></thead>
            <tbody>{$dlRows}</tbody>
          </table>
        </div>
      </div>
HTML;
        }

        $csrfJson = json_encode($csrf, JSON_UNESCAPED_SLASHES);
        $latestJson = json_encode($latestFile ?? 'onitok-infra_0.2.0_all.deb', JSON_UNESCAPED_SLASHES);
        $baseJson = json_encode((string)$cfg['base_url'], JSON_UNESCAPED_SLASHES);

        $scriptHtml = '';
        if ($isAuth) {
            $scriptHtml = <<<HTML
  <script>
    const CSRF = {$csrfJson};
    const LATEST_FILE = {$latestJson};
    const BASE_URL = {$baseJson};
    const logoutBtn = document.getElementById('logoutBtn');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', async () => {
        await fetch('/api.php?op=auth/logout', { method: 'POST', headers: { 'X-Onitok-Get': '1', 'X-CSRF': CSRF } });
        location.reload();
      });
    }
    const createBtn = document.getElementById('createTokBtn');
    if (createBtn) {
      createBtn.addEventListener('click', async () => {
        const label = (document.getElementById('tokLabel') || {}).value || '';
        const res = await fetch('/api.php?op=tokens/create', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-Onitok-Get': '1', 'X-CSRF': CSRF },
          body: JSON.stringify({ label })
        });
        const data = await res.json();
        const out = document.getElementById('tokOutput');
        if (!res.ok || !data.ok) {
          out.textContent = 'Błąd: ' + (data.error || res.status);
          return;
        }
        const f = LATEST_FILE || 'onitok-infra_0.2.0_all.deb';
        out.textContent = 'curl -fSL -H "Authorization: Bearer ' + data.token.token + '" "' + BASE_URL + '/api.php?op=download&file=' + encodeURIComponent(f) + '" -o ' + f + ' && sudo apt-get install -y ./' + f;
      });
    }
    document.querySelectorAll('.revoke-btn').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const id = btn.getAttribute('data-id');
        await fetch('/api.php?op=tokens/revoke', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-Onitok-Get': '1', 'X-CSRF': CSRF },
          body: JSON.stringify({ id })
        });
        location.reload();
      });
    });
  </script>
HTML;
        }

        return <<<HTML
<!doctype html>
<html lang="pl">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Onitok Get — Pobieranie infrastruktury (.deb)</title>
  <style>
    :root { --bg:#070b14; --card:#0f172a; --border:rgba(148,163,184,.18); --text:#f1f5f9; --muted:#94a3b8; --acc:#38bdf8; --ok:#22c55e; }
    * { box-sizing:border-box; }
    body { margin:0; font-family:Inter,system-ui,-apple-system,sans-serif; background:radial-gradient(circle at 15% 0%,#0f2942 0%,var(--bg) 45%); color:var(--text); line-height:1.55; }
    a { color:var(--acc); text-decoration:none; }
    .wrap { max-width:1120px; margin:0 auto; padding:0 20px; }
    header { position:sticky; top:0; z-index:20; backdrop-filter:blur(12px); background:rgba(7,11,20,.85); border-bottom:1px solid var(--border); }
    .nav { display:flex; align-items:center; justify-content:space-between; height:64px; gap:12px; }
    .brand { display:flex; align-items:center; gap:10px; font-weight:800; font-size:1.1rem; color:var(--text); }
    .dot { width:10px; height:10px; border-radius:50%; background:var(--acc); box-shadow:0 0 12px var(--acc); }
    .nav-links { display:flex; align-items:center; gap:16px; flex-wrap:wrap; font-size:.9rem; }
    .nav-links a { color:var(--muted); }
    .nav-links a:hover { color:var(--text); }
    .btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; padding:10px 16px; border-radius:10px; font-weight:600; font-size:.9rem; cursor:pointer; border:1px solid transparent; }
    .btn-primary { background:var(--acc); color:#04121f; }
    .btn-ghost { background:transparent; color:var(--text); border-color:var(--border); }
    .btn-sm { padding:6px 12px; font-size:.82rem; border-radius:8px; }
    .user-pill { padding:5px 10px; border-radius:999px; background:rgba(56,189,248,.12); border:1px solid rgba(56,189,248,.35); font-size:.82rem; }
    main { padding:34px 0 60px; }
    .hero { margin-bottom:24px; }
    .pill { display:inline-block; padding:4px 10px; border-radius:999px; font-size:.78rem; color:var(--acc); background:rgba(56,189,248,.12); border:1px solid rgba(56,189,248,.28); margin-bottom:10px; }
    h1 { margin:0 0 10px; font-size:clamp(1.6rem,3vw,2.3rem); line-height:1.15; }
    h1 .acc { color:var(--acc); }
    .lead { color:var(--muted); max-width:74ch; margin:0 0 16px; }
    .actions { display:flex; gap:10px; flex-wrap:wrap; }
    .grid-2 { display:grid; grid-template-columns:repeat(auto-fit,minmax(320px,1fr)); gap:18px; }
    .card { background:var(--card); border:1px solid var(--border); border-radius:14px; padding:20px; }
    .card h2 { margin:0 0 10px; font-size:1.12rem; }
    .sub { color:var(--muted); font-size:.9rem; margin:0 0 12px; }
    table { width:100%; border-collapse:collapse; font-size:.86rem; }
    th, td { text-align:left; padding:8px 6px; border-bottom:1px solid var(--border); }
    th { color:var(--muted); font-weight:600; }
    input[type=text] { flex:1; min-width:160px; padding:9px 12px; border-radius:9px; border:1px solid var(--border); background:#081020; color:var(--text); }
    .codebox { background:#060a13; border:1px solid var(--border); border-radius:10px; padding:12px; font-size:.8rem; overflow-x:auto; white-space:pre-wrap; word-break:break-all; color:#cbd5e1; margin:0; }
    .mono { font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:.8rem; }
    .badge { display:inline-block; padding:2px 8px; border-radius:999px; font-size:.75rem; font-weight:600; }
    .badge.ok { background:rgba(34,197,94,.16); color:#4ade80; }
    .badge.off { background:rgba(148,163,184,.16); color:var(--muted); }
    footer { border-top:1px solid var(--border); padding:20px 0; color:var(--muted); font-size:.84rem; text-align:center; }
  </style>
</head>
<body>
  <header>
    <div class="wrap nav">
      <a class="brand" href="/"><span class="dot"></span><span>onitok <small style="color:var(--acc);font-weight:600;">get</small></span></a>
      <nav class="nav-links">
        <a href="https://onitok.com/">Oferta</a>
        <a href="https://user.onitok.com/">Panel klienta</a>
        <a href="https://pay.onitok.com/">Płatności</a>
        <a href="https://docs.onitok.com/">Dokumentacja</a>
        {$authBar}
      </nav>
    </div>
  </header>
  <main class="wrap">
    {$mainHtml}
  </main>
  <footer>
    <div class="wrap">Onitok Infrastructure Distribution ({$baseUrl}) &bull; PersonAuth OIDC + PKCE &bull; wellmanifest/hostguard</div>
  </footer>
  {$scriptHtml}
</body>
</html>
HTML;
    }
}
