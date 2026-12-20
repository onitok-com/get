.PHONY: validate test publish check

validate:
	PYTHONPATH=/home/tom/github/wellmanifest/project-ssot/src python3 -m project_ssot validate ssot/project.ssot.json
	php -l app/lib/GetConfig.php
	php -l app/lib/GetAuth.php
	php -l app/lib/GetStore.php
	php -l app/lib/GetReleases.php
	php -l app/lib/GetRenderer.php
	php -l app/public/index.php
	php -l app/public/auth-callback.php
	php -l app/public/api.php

test: validate
	php tests/test_get.php

publish: test
	bash deploy/publish-plesk.sh

check: test
	wellman check
