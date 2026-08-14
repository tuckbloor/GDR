GDR Server v0.2.1 large-object upload patch

Extract this archive over the root of the existing GDR Laravel server.
It replaces only:
- app/Http/Controllers/Api/RepositoryController.php
- app/Services/GdrStorage.php
- routes/api.php

It does not contain or modify docker-data.
Rebuild afterward with: docker compose up -d --build
