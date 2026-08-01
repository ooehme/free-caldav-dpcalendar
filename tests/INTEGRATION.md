# Integrations-Testprotokoll

Diese Tests benötigen eine getrennte Joomla-Testinstallation mit DPCalendar.
Vorher Datenbank und Dateien sichern.

## Matrix

| Fall | Vorbereitung | Erwartung |
|---|---|---|
| Installation | ZIP über Joomla installieren | Komponente und Menü vorhanden |
| Deinstallation | Komponente deinstallieren | Keine DPCalendar-Daten geändert |
| DPCalendar fehlt | DPCalendar deaktivieren | HTTP 503, Warnung im Backend |
| Ungültige Anmeldung | Falsches Passwort | HTTP 401 mit Basic-Challenge |
| Profil anlegen | Joomla-Benutzer und zwei Kalender wählen | Profil erscheint in Übersicht |
| Geräte-Token | Token für einen Profilkalender erzeugen | Token wird genau einmal angezeigt |
| Token-Anmeldung | Joomla-Benutzername und Geräte-Token | Nur der gewählte Kalender erscheint |
| Gerätegrenze | Zweites Token mit anderem Kalender | Jedes Gerät sieht nur seine Teilmenge |
| Token widerrufen | Ein Geräte-Token widerrufen | Nur dieses Gerät erhält HTTP 401 |
| Profil deaktivieren | Profilstatus deaktivieren | Alle zugehörigen Geräte erhalten HTTP 401 |
| RO/RW-Auswahl | Token mit gemischten Berechtigungen erzeugen | RO und RW werden je Kalender gespeichert |
| Kein Kalenderzugriff | Viewlevel entziehen | Kalender fehlt in PROPFIND |
| Kalenderauflistung | Zwei Kalender freigeben | Nur beide sichtbaren `calendar-ID` |
| Einfacher Termin | Normalen Termin anlegen | Eine stabile `UID.ics`-Ressource |
| Ganztag | Ganztagstermin anlegen | `VALUE=DATE`, exklusives DTEND |
| Serie | RRULE-Serie anlegen | Master mit `RRULE` |
| Gelöschte Instanz | Serieninstanz löschen | Passendes `EXDATE` |
| Geänderte Instanz | Instanz verschieben | `RECURRENCE-ID` plus VEVENT |
| Zeitzone | Europe/Berlin verwenden | TZID und richtige UTC-Zeit |
| ETag | GET mit `If-None-Match` | HTTP 304 |
| RO-Schreibschutz | PUT/DELETE auf Termin mit RO-Token | HTTP 403 |
| RW anlegen | PUT mit UID-konformem Pfad und RW-Token | HTTP 201 und neues DPCalendar-Ereignis |
| RW ändern | PUT mit aktuellem ETag und geänderten Daten | HTTP 204, neuer ETag |
| Veralteter ETag | PUT mit falschem `If-Match` | HTTP 412 |
| RW löschen | DELETE auf Termin mit RW-Token | HTTP 204, DPCalendar-Ereignis gelöscht |
| RW verschieben | MOVE zwischen zwei RW-Kalendern | HTTP 201, gleiche UID/Event-ID im Ziel |
| MOVE-CTag | CTags vor und nach MOVE vergleichen | Quell- und Ziel-CTag geändert |
| MOVE-Rechte | Ziel RO oder ohne `core.create` | HTTP 403, Quelle unverändert |
| DPCalendar-ACL | RW-Token ohne passende create/edit/delete-ACL | HTTP 403 |
| ACL-Anzeige | Profil mit eingeschränktem Benutzer öffnen | Effektive Rechte je Kalender sichtbar |
| Eigener Termin ohne Löschrecht | `core.edit.own`, aber kein `core.delete` | PUT erlaubt, DELETE mit HTTP 403 |
| Fremder Termin | Nur `core.edit.own`, anderer Eigentümer | PUT/DELETE mit HTTP 403 |
| Checkout | Termin von anderem Benutzer ausgecheckt | PUT/DELETE mit HTTP 423 |
| Kalenderverwaltung | MKCALENDAR/PROPPATCH/Kalender-DELETE | HTTP 405, Kalender unverändert |
| Thunderbird-Alarm | VEVENT mit VALARM schreiben | Termin gespeichert, Alarm nicht übernommen |
| Nicht unterstützt | VTODO oder RDATE schreiben | HTTP 400/403 |
| Thunderbird | Netzwerk-Kalender hinzufügen | Discovery und Synchronisierung |
| DAVx⁵ | URL/Benutzer anmelden | Principal und Kalender erkannt |

## Befehle

Variablen setzen:

```bash
export DAV_URL='https://example.org/caldav/'
export DAV_USER='user'
read -s DAV_PASSWORD
```

Principal Discovery:

```bash
curl -i -u "$DAV_USER:$DAV_PASSWORD" -X PROPFIND \
  -H 'Depth: 0' \
  -H 'Content-Type: application/xml' \
  --data-binary @- "$DAV_URL" <<'XML'
<?xml version="1.0" encoding="utf-8"?>
<d:propfind xmlns:d="DAV:">
  <d:prop><d:current-user-principal/></d:prop>
</d:propfind>
XML
```

Kalenderauflistung:

```bash
curl -i -u "$DAV_USER:$DAV_PASSWORD" -X PROPFIND \
  -H 'Depth: 1' \
  "$DAV_URL"
```

Zeitbereich:

```bash
curl -i -u "$DAV_USER:$DAV_PASSWORD" -X REPORT \
  -H 'Depth: 1' \
  -H 'Content-Type: application/xml' \
  --data-binary @- "${DAV_URL}calendars/USER_ID/calendar-CALENDAR_ID/" <<'XML'
<?xml version="1.0" encoding="utf-8"?>
<c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">
  <d:prop><d:getetag/><c:calendar-data/></d:prop>
  <c:filter>
    <c:comp-filter name="VCALENDAR">
      <c:comp-filter name="VEVENT">
        <c:time-range start="20260701T000000Z" end="20260901T000000Z"/>
      </c:comp-filter>
    </c:comp-filter>
  </c:filter>
</c:calendar-query>
XML
```

ETag:

```bash
curl -i -u "$DAV_USER:$DAV_PASSWORD" \
  -H 'If-None-Match: "ETAG_FROM_FIRST_GET"' \
  'RESOURCE_URL'
```

Schreibsperre mit RO-Token:

```bash
curl -i -u "$DAV_USER:$DAV_PASSWORD" -X PUT \
  -H 'Content-Type: text/calendar' \
  --data-binary @tests/fixtures/events.ics \
  "${DAV_URL}calendars/USER_ID/calendar-CALENDAR_ID/write-test.ics"
```

RW-Termin anlegen; Dateiname und `UID` müssen übereinstimmen:

```bash
curl -i -u "$DAV_USER:$DAV_PASSWORD" -X PUT \
  -H 'Content-Type: text/calendar; charset=utf-8' \
  --data-binary @- \
  "${DAV_URL}calendars/USER_ID/calendar-CALENDAR_ID/rw-test@example.test.ics" <<'ICS'
BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//Integration Test//EN
BEGIN:VEVENT
UID:rw-test@example.test
DTSTAMP:20260730T120000Z
DTSTART:20260820T100000Z
DTEND:20260820T110000Z
SUMMARY:CalDAV write test
END:VEVENT
END:VCALENDAR
ICS
```

Kalenderübergreifend verschieben; Ressourcenname und UID bleiben unverändert:

```bash
curl -i -u "$DAV_USER:$DAV_PASSWORD" -X MOVE \
  -H 'Destination: https://example.org/caldav/calendars/USER_ID/calendar-TARGET_ID/rw-test@example.test.ics' \
  -H 'Overwrite: F' \
  "${DAV_URL}calendars/USER_ID/calendar-SOURCE_ID/rw-test@example.test.ics"
```

Das tatsächlich ausgeführte Protokoll wird bei einem Release in
`TEST_REPORT.md` festgehalten.
