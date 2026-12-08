# HomeSC housing import · ACAD 276

Run outside the public web root. Use Python 3.11+ with Pillow, requests and Beautiful Soup, and PHP 8.1+ with mysqli and mysqlnd. Use an existing HomeSC database and a private copy of the example configuration. Never publish credentials, previews, database exports or batches.

From this directory, with a private working directory in your home folder, run

```sh
python3 -m venv ~/.homesc-env
. ~/.homesc-env/bin/activate
python -m pip install -r requirements.txt
python -B test_collect.py
python collect.py ~/homesc-run --preview
```

Inspect the thumbnails, current provider pages, rent basis, move-in dates, property coordinates and batch.json before importing. Confirm the intended photo use. Keep the configuration outside the site or use the site's existing ignored configuration. In the ZIP copy config.example.php to ~/homesc-config.php and fill it in.

```sh
php import.php check ~/homesc-run/batch.json ~/homesc-config.php ~/homesc-backups
php import.php publish ~/homesc-run/batch.json ~/homesc-config.php ~/homesc-backups
```

**First publication is specific to HomeSC.** When no Moo Housing source exists, the importer expects the original 19 properties and 28 listings by ID and retires them. Never use that mode for another inventory. Check mode exercises the transaction and rolls back. Auto-increment sequences can advance. Both modes write private JSON backups of affected tables before changes. On error the transaction rolls back. For post-commit recovery, stop edits, take a new backup and have the database owner reconcile the pre-import backup by primary key. Hide newly added properties and revert old statuses before reopening. Preserve dependent reviews and saves.

Moo Housing's public sitemap supplies property pages. The collector reads public floor-plan JSON, excludes unknown room labels and checks immediate availability against visible cards. A 12-month horizon, two-mile great-circle radius from 34.0224, -118.2851, and at least two distinct, decodable photos are required. It uses provider map coordinates. Images remain hosted on the provider's CDN. The ACAD 276 project credits the source and has no separate photo license on file. Reassess permissions before reuse. Stuho and Orion/AppFolio are excluded because their terms restrict automated collection.

The importer requires a complete same-day batch of 50–100 offers. Each offer uses a stable unit content ID and room label. Reruns add only unseen offers, preserving existing admin edits. They do not refresh existing prices, galleries, or availability. Use Admin → Edit Listing to update a price or move-in date, confirm a new check date or mark leased, expired or inactive. Set an end date to hide an offer automatically. No scheduler is installed. Search filters apply to offers before grouping by property. Detail pages show all active offers and source links.
