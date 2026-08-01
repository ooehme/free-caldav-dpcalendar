# Architektur

## Geprüfte Zielversionen

Die Implementierung wurde am Quellpaket DPCalendar Free 10.11.2 vom
13. Juli 2026 geprüft. Das Paket unterstützt Joomla 5 und 6. Eine lokale
Joomla-Installation war im Entwicklungs-Workspace nicht vorhanden.

Verwendete öffentliche Schnittstellen:

- `Factory::getApplication()->bootComponent('dpcalendar')`
- `getCategory(['access' => false, 'published' => 1])`
- DPCalendar MVC-Factory mit `Events`, `Event`, `Form` und `Ical`
- `EventsModel::setState()` und `EventsModel::getItems()`
- `FormModel::save()` sowie `EventTable::store()` und `EventTable::delete()`
- `IcalModel::createIcalFromEvents()`
- Sabre VObject `Reader` zur validierten VEVENT-Abbildung
- Joomla-Identity, Viewlevels und `authorise()`
- Joomla `Authentication` samt aktivierten Authentifizierungsplugins

Die DPCalendar-Aufrufe sind in `CalendarProvider`, `EventProvider`,
`EventWriter` und `CalendarExtensionAvailability` gekapselt. Das Sabre-Backend kennt
keine DPCalendar-Tabellen.

## SabreDAV

DPCalendar Free 10.11.2 enthält Composer-Metadaten für `sabre/dav` 4.7.0,
aber nicht dessen Programmdateien. Eine verlässliche Wiederverwendung ist
damit nicht möglich. Die Komponente liefert deshalb SabreDAV 4.7.1 und alle
Laufzeitabhängigkeiten selbst mit. Der DPCalendar-Komponentenboot erfolgt
zuerst; danach wird der eigene Composer-Autoloader geladen.

## Anfragefluss

1. Joomla dispatcht `server.handle`.
2. DPCalendar wird geprüft und gebootet.
3. SabreDAV erhält einen kanonischen internen Request-Pfad.
4. Größenlimit, HTTPS und Rate-Limit-Hook laufen vor der Authentifizierung.
5. HTTP Basic wird gegen Joomla-Authentifizierungsplugins geprüft.
6. Alternativ wird ein Geräte-Token über seinen Selektor geladen und mit
   `hash_equals()` geprüft.
7. Die Joomla-Identity und der request-lokale Zugriffskontext werden gesetzt;
   anschließend prüft die Methoden-Whitelist die DAV-Operation.
8. Globale Freigabe, Profilfreigabe, Tokenfreigabe sowie Joomla-ACL werden
   geschnitten.
9. DPCalendar erzeugt die iCalendar-Daten; SabreDAV verarbeitet Filter,
   ETag, Multiget und HTTP-Antwort. Der CTag kombiniert eine eigene atomare
   Kalenderrevision mit DPCalendars externem `params.etag`-Änderungssignal.
10. Bei `PUT`/`DELETE`/`MOVE` werden zusätzlich Tokenmodus, DPCalendar-ACL und
    Checkout geprüft. `PUT` berücksichtigt bei `core.edit.own` außerdem den
    Eigentümer; `DELETE` erfordert ausdrücklich `core.delete`. Danach schreiben
    ausschließlich DPCalendar-Modelle beziehungsweise dessen Event-Tabelle.

Der DPCalendar-Kategorienbaum wird ohne seinen möglicherweise noch als Gast
gecacheten Zugriffsfilter geladen. `CalendarProvider` prüft anschließend die
Viewlevels der bereits authentifizierten Joomla-Identity ausdrücklich selbst.
Auch die Schreibprüfung verwendet direkt Joomla `authorise()`, weil
DPCalendars `CalendarModel` denselben vor der Authentifizierung aufgebauten
Kategoriencache verwenden kann.

## Benutzerprofile und Geräte-Tokens

Die Komponente besitzt ausschließlich Tabellen für Zugriffsmetadaten:

- `#__freecaldav_profiles` ordnet genau ein Profil einem Joomla-Benutzer zu.
- `#__freecaldav_profile_calendars` bildet die maximale Profilfreigabe ab.
- `#__freecaldav_tokens` enthält Gerätebezeichnung, Selektor und Token-Hash.
- `#__freecaldav_token_calendars` enthält Kalender und `ro`/`rw` je Gerät.
- `#__freecaldav_calendar_state` enthält ausschließlich den atomaren
  CalDAV-Revisionszähler je DPCalendar-Kalender.

DPCalendar-Termine werden weiterhin weder kopiert noch direkt per SQL gelesen.
Aus der Joomla-Kategorietabelle wird nur DPCalendars externer ETag als
zusätzliches Änderungssignal gelesen. Die `rw`-Spalte steuert seit Version
1.2.0 den Schreibzugriff je Gerät und Kalender. Profile und globale Freigaben
bleiben Obergrenzen.

## Schreibgrenze

`ro`-Kalender tragen Sabres `read-only`-Property. Bei `rw` wird das
Schreibrecht nur angeboten, wenn auch eine einschlägige DPCalendar-ACL
existiert. `RequestGuardPlugin` lässt `PUT`, `DELETE` und `MOVE` ausschließlich auf
kanonischen `.ics`-Ressourcenpfaden zu.

`EventPayloadMapper` bildet den von Sabre validierten VCALENDAR-Inhalt auf
DPCalendar-Felder ab. `EventWriter` führt die Operation über DPCalendars
`Form`-, `Event`- und `Events`-Schnittstellen aus. Vorhandene
DPCalendar-spezifische Felder bleiben bei Änderungen erhalten. Thunderbird-
`VALARM`-Komponenten werden akzeptiert und bewusst nicht persistiert, weil
DPCalendar dafür in diesem Schreibpfad kein entsprechendes Feld anbietet.
Das bei Lesezugriffen veränderliche DPCalendar-Feld `X-HITS` wird aus der
CalDAV-Ausgabe entfernt, damit Inhalt und ETag zwischen zwei Synchronisationen
stabil bleiben.
Löschungen verwenden nach der expliziten `core.delete`- und Checkout-Prüfung
direkt DPCalendars öffentliche `EventTable::delete()`-Methode.
Kalenderübergreifendes `MOVE` verwendet `EventTable::store()`, behält Event-ID,
UID und Ressourcenname bei und erhöht die eigenen Revisionen von Quell- und
Zielkalender atomar. Dafür sind `rw` auf beiden Kalendern, `core.delete` an der Quelle
und `core.create` am Ziel erforderlich.

Kalenderanlage, Kalenderlöschung und Kalender-`PROPPATCH` bleiben im Backend
immer `403 Forbidden`; `MKCALENDAR` wird bereits am Request-Guard verworfen.
Auch `POST` und `COPY` sind nicht freigeschaltet.

## Query- und Rewrite-Transport

Der direkte Joomla-Endpunkt nutzt `caldav_path` als internen Pfadparameter.
`RoutedRequest` übersetzt ihn in den hierarchischen SabreDAV-Pfad, während
Antwort-Hrefs den vollständigen Joomla-Endpunkt behalten. Für Clients wird
der lesbare Rewrite-Pfad `/caldav/` empfohlen. Die Rewrite-Regel setzt
`caldav_rewrite=1`, weil Nginx den ursprünglichen Request-Pfad je nach
FastCGI-Konfiguration vor PHP verbergen kann.

## Keine Übernahme des DPCalendar-CalDAV-Plugins

Es wurde kein Programmcode des offiziellen CalDAV-Backends übernommen.
Das Quellpaket wurde ausschließlich zur Prüfung der öffentlich verwendeten
Modelle, Zustände und iCalendar-Funktion untersucht.
