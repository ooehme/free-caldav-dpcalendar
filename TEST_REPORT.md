# Testprotokoll

Stand: 1. August 2026

## Geprüfte Grundlage

- PHP 8.3.32
- DPCalendar Free 10.11.2
- SabreDAV 4.7.1
- Zielplattform: Joomla 5.1+ und Joomla 6

## Automatisierte Prüfungen

| Prüfung | Ergebnis |
|---|---|
| PHP-Syntax aller eigenen PHP-Dateien | bestanden |
| Joomla Coding Standards (PHPCS) | bestanden |
| Komponentenmanifest und XML-Dateien | bestanden |
| GitHub-Release- und Joomla-Update-Manifest | bestanden |
| Migration von `com_dpfreecaldav` nach `com_freecaldav` | statisch geprüft |
| Stabile Kalender- und Terminpfade | bestanden |
| iCalendar: Einzeltermin und Ganztag | bestanden |
| iCalendar: RRULE, EXDATE und RECURRENCE-ID | bestanden |
| iCalendar: Zeitzone Europe/Berlin | bestanden |
| RW-Payload: Termin, Serie, Ausnahme und Ganztag | bestanden |
| Thunderbird-Payload mit VALARM | bestanden, Alarm bewusst ignoriert |
| Ablehnung von DPCalendar-inkompatiblem RDATE | bestanden |
| CalDAV-Time-Range-Filter | bestanden |
| ETag / bedingtes GET mit Status 304 | bestanden |
| Stabiler ETag ohne flüchtiges DPCalendar-`X-HITS` | bestanden |
| Direkter Query-Endpunkt mit hierarchischen DAV-Pfaden | bestanden |
| Rewrite-Wurzel und untergeordnete DAV-Pfade | bestanden |
| Basic-Auth-Challenge auch auf direkten Kalenderpfaden | bestanden |
| Benutzerprofil-Grenze und request-lokaler Zugriffskontext | bestanden |
| Geräte-Token mit Selektor und SHA-256-Hash | bestanden |
| Kalender-Teilmenge je Geräte-Token | bestanden |
| RO/RW-Auswahl und Speicherung je Token und Kalender | bestanden |
| RW-Methodengrenze ausschließlich auf `.ics`-Ressourcen | bestanden |
| MOVE-Zielgrenze, Principal- und Ressourcenname | bestanden |
| Eigener atomarer Kalender-CTag ohne Event-Vollscan | statisch geprüft |
| Gesperrter Kalender-DELETE als HTTP 405 ohne Sekundärfehler | bestanden |
| Effektive DPCalendar-ACL in der Profilansicht | statisch geprüft |
| DELETE ausschließlich mit explizitem `core.delete` | bestanden |
| Zugriffsebene authentifizierter Kalender trotz Gast-Initialisierung | bestanden |
| SQL-Installation, Updates 1.1.0 bis 1.3.0 und Deinstallation | bestanden |
| Migration des bisherigen Einzel-Tokens | statisch geprüft |
| Kalender-Schreibschutz und Verbot direkter DPCalendar-SQL-Zugriffe | bestanden |
| System-Cache nach Konfigurations- und Tokenänderungen | bestanden |
| Profil- und Tokenaktionen mit CSRF-/Berechtigungsprüfung | bestanden |
| Composer-Abhängigkeitsprüfung | bestanden, keine bekannten Hinweise |
| Produktions-Autoloader und SabreDAV-Laufzeit im ZIP | bestanden |

Der lokale Testlauf umfasst 19 Testgruppen und meldet null Fehler.

## Noch auf Zielsystem zu prüfen

Ein vollständiger End-to-End-Test benötigt echte Joomla-Installationen mit
Datenbank, Benutzerkonten, ACLs und Webserver. Die manuelle Matrix für Joomla
5.1, Joomla 5.2 und Joomla 6 sowie Thunderbird, Apple Kalender und DAVx⁵ steht
in `tests/INTEGRATION.md`.
