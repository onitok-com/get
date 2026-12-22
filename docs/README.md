# Dokumentacja `onitok-com/get`

1. Użytkownik otwiera `https://get.onitok.com/` i loguje się przez PersonAuth (`get-onitok-com`).
2. Po zalogowaniu może pobrać `onitok-infra_<version>_all.deb` z przeglądarki lub wygenerować 15-minutowy token CLI (`Authorization: Bearer ...`) do użycia na serwerze Ubuntu/Debian.
3. Instalacja na serwerze docelowym:
   ```bash
   sudo apt install ./onitok-infra_0.2.1_all.deb
   sudo onitok init --dir /opt/onitok/local-box --domain onitok.internal --tenant firma-xyz
   sudo onitok doctor --dir /opt/onitok/local-box
   sudo systemctl enable --now onitok-local-box.service onitok-hostguard.timer
   # Opcjonalnie (po utworzeniu /etc/onitok/discover.env z TELLMESH_NOTIFY_TOKEN=hsc_... w trybie 0600):
   # sudo systemctl enable --now onitok-discover.timer
   ```
