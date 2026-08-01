# Dateibaum

```text
free-caldav-dpcalendar/
├── .github/workflows/{ci,release}.yml
├── administrator/
│   ├── forms/{config,profile}.xml
│   ├── language/{de-DE,en-GB}/
│   ├── services/provider.php
│   ├── src/
│   │   ├── Authentication/JoomlaAuthBackend.php
│   │   ├── CalDAV/CalendarBackend.php
│   │   ├── Controller/{Config,Display,Profile}Controller.php
│   │   ├── DAV/                # Schutz, Principals und Query-Routing
│   │   ├── Exception/CalendarExtensionUnavailableException.php
│   │   ├── Extension/FreeCalDavComponent.php
│   │   ├── Field/CalendarsField.php
│   │   ├── Model/{Config,Profile}Model.php
│   │   ├── Service/             # Provider, VEVENT-Mapping und EventWriter
│   │   ├── Value/               # Kalender- und Schreibwertobjekte
│   │   └── View/{Config,Profile}/HtmlView.php
│   ├── sql/                    # Profile, Geräte-Tokens und Updates
│   ├── tmpl/{config,profile}/
│   ├── access.xml
│   ├── config.xml
│   └── vendor/                 # SabreDAV-Laufzeit im Installations-ZIP
├── docs/ARCHITECTURE.md
├── media/
├── site/
│   ├── language/{de-DE,en-GB}/
│   └── src/Controller/{Display,Server}Controller.php
├── tests/
│   ├── fixtures/{events,propfind,thunderbird-probe,write-event}.{ics,xml}
│   ├── INTEGRATION.md
│   └── run.php
├── build/{create-update-manifest.php,package.ps1}
├── composer.json
├── composer.lock
├── freecaldav.xml
├── script.php
├── README.md
├── TEST_REPORT.md
├── THIRD_PARTY_NOTICES.md
└── LICENSE
```

Der Paketbau übernimmt nur Laufzeitdateien. Entwicklungsabhängigkeiten,
Werkzeuge und der lokale Build-Ordner werden nicht in das ZIP aufgenommen.
