# free-caldav-dpcalendar

`com_freecaldav` stellt ausdrücklich freigegebene, interne
DPCalendar-Kalender als CalDAV bereit. Geräte erhalten je Kalender `ro` oder
`rw`. DPCalendar bleibt die einzige Datenquelle; die Komponente besitzt keine
Kalender- oder Termintabellen.

Projektseite: [oliveroehme.de/werkzeug/free-caldav-dpcalendar](https://oliveroehme.de/werkzeug/free-caldav-dpcalendar)

## Voraussetzungen

- Joomla 5.1 oder neuer beziehungsweise Joomla 6
- PHP 8.2 oder neuer; Joomla 6 setzt entsprechend seiner Plattformvorgaben
  PHP 8.3 oder neuer voraus
- DPCalendar, geprüft mit DPCalendar Free 10.11.2
- PHP-Erweiterungen `dom`, `mbstring`, `simplexml`, `xmlreader`, `xmlwriter`
- HTTPS für den Produktivbetrieb

Externe DPCalendar-Plugin-Kalender werden nicht angeboten.

## Installation

1. Das fertige `free-caldav-dpcalendar-1.3.0.zip` in Joomla unter
   **System → Installieren → Erweiterungen** hochladen.
2. **Komponenten → free-caldav-dpcalendar** öffnen.
3. Mindestens einen Kalender ausdrücklich freigeben.
4. HTTPS und den Rewrite konfigurieren.
5. **Verbindung prüfen** ausführen.

Beim Wechsel von `com_dpfreecaldav` werden Einstellungen, Benutzerprofile,
Geräte-Tokens und Kalenderrevisionen einmalig in `com_freecaldav` kopiert.
Anschließend müssen Rewrite-Regeln von `option=com_dpfreecaldav` auf
`option=com_freecaldav` geändert werden. Kalenderpfade heißen ab Version 1.3.0
`calendar-ID` statt `dp-ID`; Clients müssen die Kalender daher neu entdecken.
Die alte Komponente erst nach erfolgreicher Verbindungsprüfung deinstallieren.
DPCalendar-Daten werden dabei nie verändert.

## Automatische Updates

Das Manifest verwendet Joomlas Update-Mechanismus. Die Update-XML und das
Installations-ZIP werden bei einem GitHub-Release automatisch veröffentlicht:

```text
https://github.com/ooehme/free-caldav-dpcalendar/releases/latest/download/updates.xml
```

Ein Tag wie `v1.3.1` muss der Version in `freecaldav.xml` entsprechen. GitHub
Actions prüft den Code, baut das ZIP und hängt beide Dateien an das Release.

## Konfiguration

Jede Anfrage wird mit Joomla-Viewlevels und DPCalendar-Zugriffsregeln der
authentifizierten Identity geprüft. Nicht freigegebene, unveröffentlichte
oder nicht sichtbare Kalender bleiben unsichtbar.

Die global verfügbaren Kalender bilden die Obergrenze. Ein Benutzerprofil
schränkt diese Auswahl weiter ein. Jedes Gerät erhält anschließend ein eigenes
Token und kann nochmals auf eine Teilmenge der Profilkalender begrenzt werden:

```text
globale Auswahl ∩ Benutzerprofil ∩ Geräte-Token ∩ Joomla-ACL
```

Gerät einrichten:

1. Unter **Benutzerprofile** einen Joomla-Benutzer und dessen Kalender wählen.
2. Das Profil speichern.
3. Gerätenamen und benötigte Kalender wählen.
4. **Geräte-Token erzeugen** und das einmal angezeigte Token kopieren.
5. Im Client den Joomla-Benutzernamen und das Token als Passwort verwenden.

Ein Geräte-Token kann unabhängig widerrufen werden. Gespeichert werden nur
Token-Selektor und `SHA-256(token)`; der Vergleich erfolgt mit `hash_equals()`.
Je Token und Kalender wird `ro` oder `rw` gespeichert. Schreibzugriff gilt
nur, wenn zusätzlich die passende DPCalendar-/Joomla-ACL greift.
Joomla-Passwort- und alte Tokens bleiben ohne explizite `rw`-Freigabe
read-only.

## Schreibumfang

Ein `rw`-Geräte-Token kann `VEVENT`-Ressourcen per `PUT` anlegen oder ändern,
per `DELETE` löschen und per `MOVE` zwischen freigegebenen Kalendern
verschieben. Unterstützt werden:

- Titel, Beschreibung, Beginn und Ende
- Ganztag und Zeitzonen
- URL, Terminfarbe und Endzeit-Anzeige
- `RRULE`, `EXDATE` und `RECURRENCE-ID`-Ausnahmen
- bereits in DPCalendar vorhandene Orte

DPCalendar verarbeitet alle Änderungen über seine öffentlichen Modelle und
Tabellenklassen. Für neue Termine ist `core.create` nötig. Änderungen beachten
`core.edit` beziehungsweise `core.edit.own`, Eigentümer und Checkout-Sperren.
Löschungen erfordern ausdrücklich `core.delete` und beachten ebenfalls
Checkout-Sperren.

Ein kalenderübergreifendes Verschieben erfordert `core.delete` im
Quellkalender, `core.create` im Zielkalender sowie `rw` für beide Kalender.
UID und `.ics`-Ressourcenname bleiben dabei unverändert.

Die Profilansicht zeigt diese effektiven DPCalendar-Rechte je Kalender an.
Ein RW-Token allein kann fehlende Joomla-/DPCalendar-ACLs nicht erweitern.

Nicht angeboten werden Kalenderanlage, Kalenderlöschung,
Kalendereigenschaften, `VTODO`, `RDATE`, persistierte Alarme, Scheduling,
Einladungen, Anhänge sowie das automatische Anlegen von DPCalendar-Orten.
`VALARM` wird zur Thunderbird-Kompatibilität akzeptiert, aber nicht in
DPCalendar gespeichert.

## Endpunkte

Direkter Joomla-Endpunkt:

```text
https://example.org/index.php?option=com_freecaldav&task=server.handle
```

Empfohlener Client-Endpunkt:

```text
https://example.org/caldav/
```

Der direkte Endpunkt funktioniert auch für Folgerequests über den erzeugten
`caldav_path`-Parameter. Der Rewrite-Pfad ist für Clients übersichtlicher.

### Apache

Die Regeln vor der allgemeinen Joomla-Frontcontroller-Regel einfügen:

```apache
RewriteEngine On
RewriteRule ^caldav/?$ index.php?option=com_freecaldav&task=server.handle&caldav_rewrite=1&caldav_path=/ [QSA,L]
RewriteRule ^caldav/(.*)$ index.php?option=com_freecaldav&task=server.handle&caldav_rewrite=1&caldav_path=/$1 [B,QSA,L]

# Nur nötig, wenn FastCGI/PHP-FPM Authorization sonst entfernt:
SetEnvIf Authorization "(.+)" HTTP_AUTHORIZATION=$1
```

### Nginx

Vor der allgemeinen Joomla-Location:

```nginx
location ^~ /caldav/ {
    rewrite ^/caldav/?(.*)$ /index.php?option=com_freecaldav&task=server.handle&caldav_rewrite=1&caldav_path=/$1 last;
}

# Im PHP-FPM-Block:
fastcgi_param HTTP_AUTHORIZATION $http_authorization;
```

Bei Installation in einem Unterverzeichnis müssen Rewrite-Pfad und
Location entsprechend ergänzt werden.

## Client-Konfiguration

- Thunderbird: Neuer Kalender → Im Netzwerk → CalDAV → `/caldav/`
- Apple Kalender: Account hinzufügen → Anderer CalDAV-Account → Erweitert
  → Serveradresse `/caldav/`
- DAVx⁵: Anmeldung mit URL und Benutzername → Basis-URL `/caldav/`

Principal Discovery und Calendar Home Set werden von SabreDAV geliefert.

## Test mit curl

```bash
curl -u user:device-token -X PROPFIND \
  -H 'Depth: 1' \
  -H 'Content-Type: application/xml' \
  --data '<?xml version="1.0"?><d:propfind xmlns:d="DAV:"><d:prop><d:displayname/></d:prop></d:propfind>' \
  https://example.org/caldav/
```

Mit einem `ro`-Token und auf Kalenderpfaden muss ein Schreibversuch
fehlschlagen:

```bash
curl -i -u user:device-token -X DELETE \
  https://example.org/caldav/calendars/USER_ID/calendar-CALENDAR_ID/
```

Ein `rw`-Token kann eine kanonisch nach der UID benannte Ressource schreiben:

```bash
curl -i -u user:rw-device-token -X PUT \
  -H 'Content-Type: text/calendar; charset=utf-8' \
  --data-binary @event.ics \
  https://example.org/caldav/calendars/USER_ID/calendar-CALENDAR_ID/EVENT_UID.ics
```

Weitere Fälle stehen in `tests/INTEGRATION.md`.

## Sicherheit

- HTTPS bleibt standardmäßig erzwungen.
- Proxy-Header werden nur bei explizit aktiviertem Vertrauen ausgewertet.
- Anfragen sind standardmäßig auf 1 MiB begrenzt.
- XML wird mit `LIBXML_NONET` verarbeitet.
- Öffentliche Stacktraces sind deaktiviert.
- Debug-Logs enthalten Methode, DAV-Pfad, HTTP-Status und Fehlergrund.
- Authorization-Header und Passwörter werden nicht protokolliert.
- Schreibzugriff erfordert `rw` am Token und die DPCalendar-ACL.
- Kalenderverwaltung bleibt unabhängig vom Token immer gesperrt.
- Das Joomla-Plugin-Event `onFreeCalDavRateLimit` kann `false` oder eine
  positive Retry-After-Zahl zurückgeben.
- Zusätzlich wird ein Reverse-Proxy-Limit empfohlen, zum Beispiel
  `limit_req` bei Nginx oder `mod_evasive`/WAF bei Apache.

## Bekannte Einschränkungen

- Ausschließlich `VEVENT`; kein `VTODO`.
- Schreiben nur über explizite `rw`-Geräte-Tokens.
- Der Ressourcenname muss der normalisierten UID entsprechen.
- Orte müssen bereits in DPCalendar existieren.
- `RDATE`, Scheduling, Einladungen und Anhänge werden nicht übernommen.
- `VALARM` wird akzeptiert, aber nicht gespeichert.
- Nur interne, numerische DPCalendar-Kalender.
- Keine externen Kalenderplugins.
- Pro Anfrage gilt das konfigurierte Terminlimit.
- Serienausgabe und Ausnahmen verwenden bewusst DPCalendars öffentliches
  `IcalModel`; dessen Verhalten ist versionsabhängig.
- DPCalendar 10.11.2 expandiert Serien für Exportzwecke bis Anfang 2038.
- Für andere DPCalendar-Hauptversionen ist ein Integrationstest erforderlich.

Technische Details stehen in `docs/ARCHITECTURE.md`.
