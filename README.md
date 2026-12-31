# Easee Wallbox

Symcon-Bibliothek für die **Easee Home** Wallbox über die Easee-Cloud.
Die Ladeleistung lässt sich von außen vorgeben (Skript, Ablaufplan, Energiemanager). Für den Wallbox-Baustein von Loxone gibt es eine passende Darstellung.

Entwickelt und getestet mit einer Easee Home. Mit **Easee Charge** hat ein Nutzer die Anzeige bestätigt, das Steuern ist dort noch ungetestet.

**Aktuelle Version:** 1.1 (Build 36, 31.12.2026)

## Warum Cloud?

Easee bietet eine lokale Steuerung per OCPP bisher nur als Beta an: Stromregelung erst ab Firmware 344, Phasenumschaltung weiterhin nur über die Cloud. Deshalb läuft das Modul über die Easee-Cloud-API.

## Aufbau

```
WebSocket Client (Symcon-I/O, für Push)
└── Easee Cloud (Splitter, Präfix EASEECLOUD)
    ├── Easee Wallbox (Gerät, Präfix EASEE)
    └── Easee Equalizer (Gerät, Präfix EASEEEQ, optional)
```

- **Easee Cloud**: Anmeldung, Token, alle Anfragen an Easee, Schutz vor dem API-Limit, Push (SignalR).
- **Easee Wallbox**: Variablen, Umrechnung Leistung → Strom/Phasen, Befehle.
- **Easee Equalizer**: liest Netzbezug, Einspeisung und Zählerstände mit.

Beim Anlegen der Wallbox-Instanz bietet Symcon an, die Cloud-Instanz mit anzulegen (oder eine vorhandene zu nutzen); die Cloud-Instanz bekommt immer einen eigenen WebSocket Client. Dessen Adresse setzt das Modul selbst – dort nichts eintragen. Das geht nicht anders: Die Adresse enthält das Zugangs-Token der Easee-Cloud, und das ändert sich bei jedem Verbindungsaufbau. Das Modul ändert nur diesen eigenen WebSocket Client und nur Adresse, Zertifikatsprüfung und „Aktiv“.

## Installation

Im **Module Store** unter „Easee Wallbox“ – oder in Symcon: **Kerninstanzen → Modulverwaltung (Module Control) → Hinzufügen** und diese Adresse eintragen:

```
https://github.com/peterchrisben/EaseeWallbox
```

Voraussetzung: Symcon 9.0 oder neuer, Easee-Konto mit Zugriff auf die Wallbox, Internetverbindung.

<a id="hilfe-einrichtung"></a>

## Einrichtung

1. Instanz **Easee Wallbox** anlegen.
2. In der Instanz **Easee Cloud** unter **„Zugangsdaten“**: Benutzer und Passwort der Easee-App eintragen → „Verbindung testen“. Das Ergebnis mit den Seriennummern der Wallboxen steht direkt unter dem Button.
3. In der Instanz **Easee Wallbox** unter **„Einrichtung“**: Seriennummer eintragen, „Änderungen übernehmen“. Einheit (kW/W) und Regelmodus stehen unter **„Ladeleistung und Regelung“**. Ab jetzt werden die Werte angezeigt.
4. Zum **Steuern** im Bereich **„Steuerung“** das Häkchen **„Steuerung freigeben – Ladeleistung aus Symcon vorgeben“** setzen und übernehmen – es ist bei neuen Instanzen aus.
5. Button **„Phasenmodus der Wallbox auf Automatisch“** einmal drücken (nötig für die automatische Phasenumschaltung, geht nur mit freigegebener Steuerung).

**Hilfe im Formular:** Jeder Bereich hat ganz unten „Hilfe zu diesem Abschnitt“ mit kurzen Erklärungen und dem Knopf „In der Doku lesen“, der zur passenden Stelle hier führt.

**Überblick oben im Formular:** Ganz oben steht in einer Zeile das Wichtigste – bei der Wallbox Verbindung, Status, Leistung, Phasen, Vorgabe, Ladevorgang, letzte Aktualisierung und ob die Steuerung freigegeben ist; darunter Seriennummer, Regelmodus und Firmware. Bei der Cloud: Push-Verbindung (seit wann), Abfragen der letzten 5 Minuten, Anzahl Wallboxen im Konto und letzte Anfrage. Fehlt noch etwas, steht dort, was als Nächstes zu tun ist. „Einrichtung“ bzw. „Zugangsdaten“ sind aufgeklappt, solange die Einrichtung fehlt, danach zugeklappt. Der Überblick wird beim Öffnen des Formulars erstellt.

<a id="hilfe-steuerung"></a>

## Steuerung freigeben

In der Wallbox-Instanz gibt es den Bereich **„Steuerung (freigegeben)“** bzw. **„Steuerung (nicht freigegeben)“** mit dem Häkchen **„Steuerung freigeben – Ladeleistung aus Symcon vorgeben“** (bis Build 30: „Modul aktiv“). Bei **neuen Instanzen ist es aus** (seit Build 29). Bestehende Instanzen behalten ihre Einstellung.

> **Achtung bei mehreren Wallboxen:** Das Modul ist für **eine einzelne Wallbox am eigenen Stromkreis** ausgelegt und nur so getestet. Das Modul rechnet die Ladeleistung in Ampere um und gibt sie bei Easee dem ganzen Stromkreis vor, nicht der einzelnen Wallbox – mehrere Stationen müssen sie sich also teilen. Außerdem korrigiert es Abweichungen – auch ohne eigene Vorgabe hält es den vorgefundenen Strom fest. Hängen mehrere Stationen am Stromkreis oder regelt ein Lastmanagement bzw. Equalizer, die Steuerung **nicht freigeben** und das Modul nur zur Anzeige nutzen.

**Nicht freigegeben (nur Anzeige):**

- Das Modul regelt nicht, fragt die Wallbox nicht ab und sendet ihr nichts. Einzige Ausnahme ist das Aufheben der Vorgabe direkt nach dem Ausschalten (siehe unten).
- Die Werte (Status, Leistung, Phasen …) kommen nur per Push. Ist die Push-Verbindung unterbrochen, bleiben sie so lange stehen.
- Ziel-Ladeleistung, „Laden erlaubt“ und Phasenwahl (von Hand, aus Loxone, per KNX …) werden gemerkt, aber nicht gesendet.
- „Wallbox eingeschaltet“ und „Kabel dauerhaft verriegeln“ lassen sich nicht schalten (Fehlermeldung). Die Buttons „Jetzt aktualisieren“, „Phasenmodus der Wallbox auf Automatisch“ und „Wallbox neu starten“ bewirken nichts.

**Beim Ausschalten** (Häkchen weg, „Änderungen übernehmen“) gibt Symcon die Wallbox ab:

1. Regelung, Wächter und Abfragen stoppen sofort.
2. Die letzte Vorgabe wird aufgehoben. Dazu sendet das Modul einmal den „Höchststrom je Phase“ (Standard 16 A) auf allen drei Phasen mit 1 Minute Ablaufzeit. Danach gilt laut Easee der Strom, der für den Stromkreis für den Betrieb ohne Cloud hinterlegt ist (`offlineMaxCircuitCurrent`). Ist er niedrig eingestellt, lädt das Auto entsprechend langsamer.
3. „Letzter Befehl“ zeigt „Steuerung ausgeschaltet – Vorgabe aufgehoben“.

| Zustand vorher | Nach dem Ausschalten, Auto angesteckt |
|---|---|
| Vorgabe z. B. 1,4 kW | kann sofort mit voller Leistung laden, auch 3-phasig |
| Vorgabe 0 kW oder „Laden erlaubt“ aus | **kann sofort mit voller Leistung laden** – die Sperre kam von Symcon und wird mit aufgehoben |
| Wallbox ausgeschaltet („Wallbox eingeschaltet“ aus) | bleibt aus – das ist eine Einstellung der Wallbox |

> **Nur das Laden stoppen?** Dann die Steuerung freigegeben lassen und „Laden erlaubt“ ausschalten oder 0 kW vorgeben.

- **Easee-Cloud gerade nicht erreichbar:** Das Modul versucht das Aufheben nach 1, 2, 5, 10 und 15 Minuten erneut; „Letzter Befehl“ zeigt den Stand. Klappt es nicht, steht eine Warnung im Symcon-Log. Die alte Vorgabe kann dann weiter gelten. Abhilfe: Steuerung kurz ein- und wieder ausschalten oder das Fahrzeug abstecken.
- **Instanz löschen oder Seriennummer entfernen:** Dabei wird nichts aufgehoben. Deshalb vorher die Steuerung ausschalten.

**Beim Einschalten** liest das Modul die Wallbox neu ein und sendet die gemerkte Vorgabe. Gab es noch nie eine, übernimmt es den aktuellen Strom der Wallbox (siehe „Regelmodus“).

<a id="hilfe-loxone"></a>

## Darstellung für Loxone

In der Wallbox-Instanz gibt es das Häkchen **„Darstellung für Loxone“** (Standard: an).

**An:** Die Variablen heißen wie die Ein- und Ausgänge des Wallbox-Bausteins in Loxone Config, Kürzel in Klammern. Zusätzlich zeigt die Instanz den Bereich „Loxone“ mit der Zuordnung samt Variablen-ID. Typ und Einheit passen zum Baustein.

**Aus:** neutrale Namen, z. B. „Ziel-Ladeleistung“, „Laden aktiv“; der Bereich „Loxone“ ist ausgeblendet. Sinnvoll, wenn kein Loxone im Einsatz ist.

| Loxone-Baustein | Variable (Ident) | Typ | Einheit | Richtung |
|---|---|---|---|---|
| Ausgang **Tp** (Ziel-Ladeleistung) | Ziel-Ladeleistung (Tp) (`TargetPower`) | Float | kW | Loxone → Wallbox (Aktion) |
| Ausgang **Ca** (Laden erlaubt) | Laden erlaubt (Ca) (`ChargingAllowed`) | Boolean | – | Loxone → Wallbox (Aktion) |
| Eingang **Vc** (Fahrzeug verbunden) | Fahrzeug verbunden (Vc) (`VehicleConnected`) | Boolean | – | Wallbox → Loxone |
| Eingang **Cac** (Laden aktiv) | Laden aktiv (Cac) (`Charging`) | Boolean | – | Wallbox → Loxone |
| Eingang **Cp** (Aktuelle Ladeleistung) | Aktuelle Ladeleistung (Cp) (`Power`) | Float | kW | Wallbox → Loxone |
| Eingang **Mr** (Zählerstand) | Zählerstand (Mr) (`LifetimeEnergy`) | Float | kWh | Wallbox → Loxone |

- Umbenannt werden nur Standardnamen. Eigene Namen bleiben beim Umschalten erhalten. Idents und Variablen-IDs ändern sich nie, bestehende Verknüpfungen bleiben also gültig.
- Der Baustein arbeitet mit kW: „Einheit der Ladeleistung“ auf kW lassen (Standard). Bei W zeigt der Bereich „Loxone“ einen Hinweis.
- Als Regelmodus „Direkt“ wählen (Standard): Die Regelung macht Loxone, das Modul setzt die Vorgabe ohne eigene Verzögerung um.
- Wird ein Zählerstand über einen virtuellen Eingang in Loxone geschrieben: dort den Höchstwert passend erhöhen (Standard 100).
- Der Zählerstand (Mr) kommt von der Easee-Cloud nur etwa stündlich – auch die Easee-App zeigt ihn so alt. Siehe Abschnitt „Zählerstand fortschreiben“.

Ohne Häkchen funktioniert alles genauso – es ändern sich nur Namen und Anzeige.

## Zählerstand fortschreiben

Die Easee-Cloud liefert den Zählerstand (Mr, Lebensdauer-Energie) nur etwa einmal pro Stunde und am Ende eines Ladevorgangs. Die Energie des laufenden Ladevorgangs meldet sie dagegen alle paar Minuten. Wer in Loxone oder Symcon mit dem Zählerstand rechnet (Wallbox-Baustein, Zählerbaustein, Archiv), bekommt sonst einmal pro Stunde einen Sprung von bis zu 11 kWh.

Mit der Einstellung **„Zählerstand zwischen den Cloud-Updates fortschreiben“** (Bereich Abfrageintervalle, Standard an) rechnet das Modul dazwischen:

`Zählerstand = letzter Cloud-Zählerstand + (Energie Ladevorgang jetzt − Energie Ladevorgang beim Cloud-Zählerstand)`

- Beide Werte stammen aus demselben Messwerk der Wallbox; es wird nichts aus Leistung und Zeit geschätzt. Die Abweichung ist nur Rundung und Zeitversatz.
- **Geht die Energie des Ladevorgangs zurück**, bleibt der Zählerstand zunächst stehen. Kommt der alte Wert wieder, war es nur ein Aussetzer oder ein verspäteter älterer Wert. Steigen die Werte von unten neu an, ist es ein neuer Ladevorgang, und der Zuwachs wird nachgetragen. (Bis Build 34 galt jeder Rückgang als neuer Ladevorgang, dadurch konnte Energie doppelt gezählt werden.)
- Sprünge, die in der vergangenen Zeit nicht geladen worden sein können, zählen erst mit dem nächsten Cloud-Wert.
- Der Wert läuft **nie rückwärts**. Liegt er beim nächsten Cloud-Wert zu hoch, bleibt er so lange stehen, bis der echte Zählerstand ihn eingeholt hat.
- **Zu hoher Zählerstand:** Im Bereich „Abfrageintervalle“ stehen der angezeigte Zählerstand und der letzte Wert von Easee nebeneinander. Der Button **„Zählerstand auf Easee-Wert setzen“** korrigiert ihn sofort. Der Zählerstand sinkt dabei – Archiv und nachgelagerte Zähler sehen diesen Sprung. Schon archivierte Werte ändert das Modul nicht.
- Im Debug zeigt „Zählerstand“ jeden Cloud-Wert und jeden Rückgang des Ladevorgangs mit Herkunft (Push oder Abfrage), Zeit und Zustand der Push-Verbindung – so lässt sich prüfen, wie nah die Fortschreibung am echten Wert liegt.
- **Ohne Häkchen** wird der Cloud-Wert unverändert angezeigt (Verhalten bis Build 14). Wer einen eigenen Zähler an der Wallbox hat, braucht die Fortschreibung nicht.

<a id="hilfe-ems"></a>

## NRG-Stack EMS (nur Messen)

Mit **„Messwerte für das NRG-Stack EMS bereitstellen“** (Bereich „NRG-Stack EMS“, Standard aus) bietet die Instanz ihre Messwerte nach der Schnittstelle „charger“ (Version 1.13) des NRG-Stack an ([Beschreibung](https://github.com/DG65/NRGChargerHub/blob/main/docs/EIGENES_WALLBOX_MODUL.md)). Das NRG-Stack EMS ab Version 0.110.0 findet die Wallbox dann selbst über `EASEE_GetFunctions` und liest mit:

- Ladeleistung in **Watt** – zeigt das Modul kW an, kommt dafür die Variable „Ladeleistung (W)“ dazu
- Zählerstand (kWh, mit Fortschreibung), Status, Fahrzeug verbunden, aktive Phasen, Seriennummer
- Zeitpunkt des letzten Kontakts zur Cloud (zählt nicht, solange die Wallbox als offline gemeldet ist)

**Gesteuert wird die Wallbox darüber nicht** – das bleibt bei diesem Modul (Ziel-Ladeleistung). Das EMS bekommt dazu die Angabe „wird von einem anderen System geregelt“. Damit die Werte nie älter als 10 Minuten sind, fragt das Modul die Cloud bei eingeschaltetem Schalter spätestens alle 5 Minuten ab (kostet etwa eine Abfrage je 5 Minuten). Das gilt nur mit freigegebener Steuerung – sonst kommen die Werte allein per Push und können älter werden.

<a id="hilfe-variablen"></a>

## Variablen auswählen

Im Bereich **„Variablen auswählen“** lassen sich Variablen abwählen, die man nicht braucht (z. B. Spannungen, Ströme je Phase, Firmware). Standard: alle angehakt – wer nichts ändert, behält alles wie bisher.

- Ohne Haken wird die Variable beim Übernehmen **gelöscht**. Wieder anhaken legt sie neu an (mit dem zuletzt bekannten Wert, aber neuer ID).
- **Archivierte Variablen bleiben** und sind in der Liste mit „wird archiviert – bleibt“ markiert. Zum Entfernen zuerst die Archivierung ausschalten.
- **Benötigt eine eingeschaltete Funktion eine Variable**, bleibt sie ebenfalls (Hinweis „benötigt für …“), z. B. „Aktive Phasen“ für das NRG-Stack EMS.
- Nicht in der Liste und immer vorhanden: Ziel-Ladeleistung, Laden erlaubt, Fahrzeug verbunden, Laden aktiv, Aktuelle Ladeleistung, Zählerstand, Status, Online, Letzte Aktualisierung, Letzter Befehl.
- Die Regelung arbeitet unverändert: Werte abgewählter Variablen merkt sich das Modul intern. Die Phasenwahl bleibt auch ohne Variable erhalten und lässt sich per `RequestAction` weiter setzen.

## Schnittstelle für Steuerbausteine

Ein Steuerbaustein (z. B. ein Modul, das die Wallbox mit einer übergeordneten Steuerung verbindet) kann die Wallbox-Instanz direkt ansprechen, ohne einzelne Variablen zu verknüpfen. Er wählt nur die Instanz aus und nutzt diese Funktionen (Typ `Wallbox`, Leistung in kW, Energie in kWh – unabhängig von der eingestellten Einheit):

- `EASEE_ConnectorInfo` – unterstützte Typen und die Variablen, deren Änderung einen neuen Zustand bedeutet (Fahrzeug verbunden, Laden aktiv, Leistung, Zählerstand, Online)
- `EASEE_ConnectorState` – Zustand aus den gespeicherten Werten (`connected`, `charging`, `power`, `energy`, `online`, `limit`, `enabled`); fragt die Cloud nie ab
- `EASEE_ConnectorCommand` – `limit` (Ziel-Ladeleistung in kW) und `enable` (Laden erlaubt 1/0). Beides läuft über die Variablenaktion, Wächter, Schutzlogik und Phasenumschaltung greifen also wie bei einer Vorgabe von Hand. Ist die Steuerung nicht freigegeben, wird der Wert gemerkt und `false` zurückgegeben.
- `EASEE_ConnectorLink` – nur Anzeige: Solange ein Baustein verknüpft ist, zeigt die Variable **„Gesteuert von“** „Name #ID“ (mehrere mit Komma). Gelöschte Bausteine entfernt das Modul beim Übernehmen und nach dem Symcon-Start.

Verknüpft wird ausschließlich im Steuerbaustein; in der Wallbox-Instanz gibt es dafür keine Einstellung.

<a id="hilfe-equalizer"></a>

## Easee Equalizer (nur lesen)

Wer einen Easee Equalizer hat, kann ihn als eigene Instanz **Easee Equalizer** anlegen. Sie hängt an derselben Easee Cloud wie die Wallbox und braucht nur die Seriennummer (die Liste unten im Formular zeigt alle Equalizer des Kontos).

| Variable | Bedeutung |
|---|---|
| Netzleistung | Bezug minus Einspeisung in kW: positiv = Bezug, negativ = Einspeisung (Überschuss) |
| Netzbezug / Einspeisung | Leistung in kW |
| Zählerstand Bezug / Einspeisung | in kWh |
| Letzter Leistungswert | Zeitpunkt der Messung bei Easee – zeigt, wie alt der Wert ist |

- Die Instanz verändert nichts am Equalizer.
- **Aktualität:** Wie oft neue Werte kommen, bestimmt Easee. Im ersten Praxistest kam die Leistung mehrmals pro Minute, nach Berichten anderer Nutzer kann es bei gleichmäßigem Verbrauch auch einige Minuten dauern; Zählerstände kommen deutlich seltener. Zum Erkennen von Überschuss geeignet, für eine schnelle Regelung nicht.
- Noch in Erprobung (Beta): Der Autor hat selbst keinen Equalizer, Rückmeldungen sind willkommen.

## Verbindung mit KNX über connect2KNX

Wer [connect2KNX](https://github.com/peterchrisben/connect2KNX-Dokumentation) nutzt, kann dort eine Instanz **Easee Wallbox** oder **Easee Equalizer** auswählen. Beide beschreiben ihre Variablen selbst: connect2KNX schlägt gleich den passenden KNX-Datentyp vor und zeigt bei Zuständen wie „Status“, was die Zahlen bedeuten (z. B. 3 = Lädt). Nur die Gruppenadressen trägt man selbst ein.

- Ab connect2KNX Build 258 gibt es für die Wallbox den Bereich **„Schnell einrichten“**: Laden erlaubt, Ladeleistung und Phasenwahl mit Adresse und Rückmeldung, darunter die Werte zur Anzeige.
- Angeboten werden nur Variablen, die in der Instanz angelegt sind.
- Steuern über KNX (Ziel-Ladeleistung, Laden erlaubt, Phasenwahl, Wallbox ein/aus, Kabelverriegelung) wirkt nur mit **freigegebener Steuerung**.
- Ohne connect2KNX ändert sich nichts.

## Regelmodus

**Beim ersten Freigeben der Steuerung** sendet das Modul nichts an die Wallbox. Es übernimmt den aktuellen Strom der Wallbox als „Ziel-Ladeleistung (Tp)“ (z. B. 16 A × 3 Phasen → 11,04 kW). Erst wenn du oder Loxone eine Vorgabe setzt, regelt das Modul.

**Direkt (Standard):** Die Vorgabe wird sofort umgesetzt. Es gibt keine Hysterese, keine Verzögerung und keine Mindeständerung. 0 bedeutet Pause.

<a id="hilfe-schutzlogik"></a>

**Mit Schutzlogik:** Das Modul bremst häufige Wechsel selbst. Gedacht für den Betrieb ohne übergeordnete Regelung. Einstellungen im Bereich „Schutzlogik“:

| Einstellung | Standard | Bedeutung |
|---|---|---|
| Startverzögerung | 60 s | so lange muss die Vorgabe reichen, bevor das Laden beginnt |
| Stoppverzögerung | 120 s | so lange lädt das Auto noch mit Mindeststrom weiter, bevor es pausiert |
| Phasenwechsel erst nach | 120 s | so lange muss die andere Phasenzahl passen, bevor umgeschaltet wird |
| Mindestabstand zwischen Phasenwechseln | 300 s | häufiger wird nicht umgeschaltet |
| Mindeständerung | 200 W | kleinere Änderungen werden nicht gesendet |

## Wächter: kein ungewollter Ladestart

Easee setzt den dynamischen Strom beim Abstecken des Fahrzeugs und beim Neustart auf den Standardwert zurück (Easee Home: 40 A). Beim nächsten Anstecken oder Einschalten würde die Wallbox deshalb mit vollem Strom loslegen – auch wenn im Modul Pause (0 kW) vorgegeben ist. Seit Build 5 passt das Modul darauf auf (nur mit freigegebener Steuerung):

- **Fahrzeug angesteckt** oder **Wallbox eingeschaltet** (egal ob über das Modul, die Easee-App oder einen Taster): Die aktuelle Vorgabe wird sofort erneut gesendet, eine Pause ohne Wartezeit. 15 s später prüft eine Kontrollabfrage, ob die Wallbox sie übernommen hat.
- **„Wallbox eingeschaltet“ über das Modul:** Erst wird die Vorgabe gesendet, dann eingeschaltet, danach noch einmal gesendet.
- **Soll-Ist-Abgleich:** Lädt die Wallbox, obwohl Pause vorgegeben ist, oder meldet sie einen anderen dynamischen Strom als zuletzt gesendet, sendet das Modul die Vorgabe erneut – höchstens alle 20 s und erst 20 s nach dem letzten Senden. Nach 3 erfolglosen Versuchen gibt es eine Meldung im Log; eine Pause wird dann weiter jede Minute gesendet, eine reine Stromabweichung nicht mehr (bis zur nächsten neuen Vorgabe).
- „Letzter Befehl“ zeigt den Grund, z. B. „Fahrzeug angesteckt, Pause (Vorgabe 0)“. Details im Debug unter „Wächter“.
- **Wallbox „angehalten“** (z. B. Pause in der Easee-App, Strombegrenzung „Dynamischer Ladestrom zu niedrig“): Soll geladen werden, setzt das Modul die Wallbox sofort fort – erst „Laden fortsetzen“, ab dem 2. Versuch Ladestrom-Freigabe direkt auf den Höchststrom. Hilft das 3-mal nicht, gibt es eine Meldung im Log und weitere Versuche nur noch alle 5 Minuten. Variable „Ladestrom-Freigabe der Wallbox“ zeigt den Wert. Hinweis: Eine Pause in der Easee-App wird dadurch aufgehoben, sobald Loxone Leistung vorgibt – Loxone hat Vorrang.

Ein Anlauf von wenigen Sekunden beim Anstecken lässt sich über die Cloud nicht ganz ausschließen: Die Wallbox entscheidet selbst, und das Modul erfährt es erst per Push.

<a id="hilfe-regelung"></a>

## Umrechnung Leistung → Strom (Standard: 230 V, 6–16 A, abrunden, 1 A)

| Vorgabe | Ergebnis |
|---|---|
| unter 1,38 kW | Pause (einstellbar: „mit Mindeststrom laden“) |
| 1,38 – 3,68 kW | 1-phasig, 6 – 16 A |
| 3,68 – 4,14 kW | Lücke: 1 × 16 A (einstellbar: „nächster Wert“) |
| ab 4,14 kW | 3-phasig, 6 – 16 A |

Die Easee bekommt Ampere. Bei 1 A Auflösung sind das Stufen von ca. 230 W (1-phasig) bzw. 690 W (3-phasig). Beispiel: 11,0 kW → 15 A × 3 = 10,35 kW. Mit „0,1 A“ wird es genauer, falls die Wallbox das umsetzt (im Test prüfen). Der Button **„Berechnung anzeigen“** zeigt jederzeit unter den Buttons, was gesendet würde.

Gesendet wird der dynamische Circuit-Strom je Phase (P1/P2/P3). 1-phasig bedeutet P2 = P3 = 0 A.

<a id="hilfe-phasen"></a>

**Phasenwechsel:** Die Easee unterbricht die Ladung dabei selbst kurz (Status „Warte auf Start“), schaltet um und lädt nach ca. 25–30 s weiter – in beide Richtungen, das Modul muss dafür nichts tun. Jeder Wechsel steht in „Letzter Befehl“ und im Debug; mit **„Phasenwechsel im Symcon-Log melden“** (Standard an) zusätzlich im Symcon-Log (als Benachrichtigung). Wer häufige Wechsel vermeiden will, nimmt den Regelmodus „Mit Schutzlogik“ (Phasenwechsel verzögert, Mindestabstand) oder begrenzt die Vorgabe in der übergeordneten Regelung.

## Ströme und Strombegrenzung

Die Easee misst den Strom an ihren Anschlussklemmen. Bei „3 Phasen + N + PE“ (Standard, in Deutschland üblich) gilt: T1 = PE, T2 = N, T3 = L1, T4 = L2, T5 = L3. Das Modul zeigt Strom L1, L2, L3 und N. Beim 1-phasigen Laden fließt derselbe Strom über L1 und N zurück – beide zeigen dann z. B. 10 A. Für IT-Netze (ohne N) gibt es die Einstellung „Ohne N“.

„Strombegrenzung (Easee)“ ist die Meldung der Wallbox, was den Ladestrom gerade begrenzt (z. B. „Begrenzt durch Wallbox-Maximum“, „Dynamischer Ladestrom zu niedrig“). Sie kommt auch während des Ladens und ist kein Fehler; 0 = „Keine Begrenzung“.

<a id="hilfe-push"></a>

## Push

Die Werte kommen über SignalR (WebSocket). Das Modul verbindet sich zuerst **direkt** mit `streams.easee.com` (ohne vorherige Aushandlung). Kommt keine Verbindung zustande, versucht es beim nächsten Mal die Verbindung **mit Aushandlung** – und wechselt so lange hin und her, bis eine klappt (Wartezeit 10 s bis 5 min). Welche Art gerade genutzt wird, steht im Debug der Cloud-Instanz („WebSocket wird verbunden (direkt)“). Ohne Push läuft alles per Abfrage weiter, nur langsamer.

**Zugangs-Token:** Das Modul erneuert es schon etwa 15 min vor dem Ablauf. Antwortet Easee dabei nicht, benutzt es das alte Token weiter und versucht es nach einer Minute wieder.

**Überwachung (seit Build 11):**
- Fällt die Verbindung aus (Server trennt, Netzwerk weg, WebSocket Client meldet einen Fehler), verbindet das Modul automatisch neu – erst nach 10 s, dann mit wachsender Wartezeit bis 5 min, unbegrenzt oft.
- Zusätzlich prüft das Modul alle 5 min, ob Push laufen soll, aber weder verbunden noch ein Versuch geplant ist, und stößt dann einen neuen Versuch an.
- Bleibt Push **länger als 15 min** weg, setzt das Modul die Verbindung komplett neu auf – wie mit dem Button „Push neu verbinden“, dazu mit einem frischen Zugangs-Token. Danach wieder nach 30 min, 1 h und dann alle 2 h.
- Unten in der Cloud-Instanz zeigt der Bereich **„Push“** im **Push-Verlauf** die letzten Verbindungen und Fehler mit Uhrzeit. Bei Problemen hilft ein Screenshot davon am meisten.
- Den WebSocket Client nicht von Hand einschalten oder ändern: Adresse und „Aktiv“ setzt das Modul selbst.
- Nach **3 Fehlversuchen in Folge oder 10 min ohne Verbindung** steht eine **Fehlermeldung (rot) im Symcon-Log** und in „Letzter Fehler“ – einmal pro Ausfall. Ist die Verbindung wieder da, folgt eine **Erledigt-Meldung** „Push-Verbindung wieder hergestellt – alles läuft wieder“ – auch nach kürzeren Abbrüchen, bei denen der WebSocket Client selbst einen Fehler ins Log geschrieben hat.
- Allgemein gilt: Auf jede Warnung oder Fehlermeldung des Moduls im Symcon-Log folgt eine Erledigt-Meldung, sobald wieder alles passt (z. B. „Wallbox folgt wieder der Vorgabe“, „Wallbox lädt wieder“). Sie erscheint als **Benachrichtigung** (lila) im Statusprotokoll der Konsole – grün einfärben können Module dort nicht.
- In der Zwischenzeit kommen die Werte per Abfrage (lädt: alle 30 s), die Regelung läuft also weiter.

<a id="hilfe-abfragen"></a>

## API-Limit

- Werte kommen per **Push**. Eine Abfrage läuft dann nur alle 10 min zur Kontrolle.
- Ohne freigegebene Steuerung fragt die Wallbox-Instanz gar nicht ab.
- Ohne Push richtet sich die Abfrage nach dem Zustand: lädt 30 s, angesteckt 2 min, kein Fahrzeug 10 min (einstellbar unter „Abfrageintervalle“).
- Statusabfragen sind bei Easee auf 100 je 5 Minuten begrenzt. Das Modul zählt mit (Variable in der Cloud-Instanz) und hält selbst bei 90 an.
- Befehle werden nur gesendet, wenn sich Strom oder Phasen wirklich ändern. Technischer Mindestabstand: 5 s.
- Bei HTTP 429 oder einer IP-Sperre durch Easee pausiert das Modul automatisch und versucht es später wieder.

## Öffentliche Funktionen

```php
EASEE_SetChargingPower(int $InstanzID, float $Leistung);   // in kW oder W (je nach Einstellung)
EASEE_SetChargingAllowed(int $InstanzID, bool $Freigabe);
EASEE_SetPhaseSelection(int $InstanzID, int $Auswahl);     // 0 = automatisch, 1 = fest 1-phasig, 3 = fest 3-phasig
EASEE_Update(int $InstanzID);
EASEE_SetChargerEnabled(int $InstanzID, bool $Ein);
EASEE_SetCableLock(int $InstanzID, bool $Verriegeln);
EASEE_SetChargerPhaseModeAuto(int $InstanzID);
EASEE_Reboot(int $InstanzID);
EASEE_GetCalculation(int $InstanzID);                      // Text: was würde gesendet
EASEE_GetFunctions(int $InstanzID);                        // Messwerte für das NRG-Stack EMS (leer, wenn aus)
EASEE_SelectAllVariables(int $InstanzID, bool $Show);      // Formular: alle wählbaren Variablen an-/abhaken
EASEE_ConnectorInfo(int $InstanzID);                       // Schnittstelle für Steuerbausteine (JSON)
EASEE_ConnectorState(int $InstanzID, string $Type);        // Zustand für „Wallbox“ (JSON, kW/kWh)
EASEE_ConnectorCommand(int $InstanzID, string $Type, string $Command, float $Value); // „limit“ kW / „enable“ 1/0
EASEE_ConnectorLink(int $InstanzID, string $Type, int $ControllerID, bool $Linked);  // nur Anzeige „Gesteuert von“
EASEE_GetKNXDescription(int $InstanzID);                   // Beschreibung für connect2KNX (JSON)

// Easee Equalizer und Easee Cloud
EASEEEQ_Update(int $InstanzID);                            // Equalizer: Werte jetzt abfragen
EASEEEQ_GetKNXDescription(int $InstanzID);                 // Beschreibung für connect2KNX (JSON)
EASEECLOUD_TestConnection(int $InstanzID);
EASEECLOUD_ReconnectPush(int $InstanzID);
```

Die Befehle an die Wallbox wirken nur mit freigegebener Steuerung. `EASEE_SetChargingPower`, `EASEE_SetChargingAllowed` und `EASEE_SetPhaseSelection` merken sich sonst den Wert.

## Testreihenfolge

1. `tests/RechenTest.php` als Skript in Symcon ausführen (prüft nur die Umrechnung).
   `php tests/FormularTest.php` (ohne Symcon) prüft, dass keine Beschriftung eines Eingabefelds länger als 38 Zeichen ist.
2. Cloud-Instanz: „Verbindung testen“.
3. Wallbox-Instanz: Seriennummer eintragen, Werte beobachten. Kommen sie per Push? Das zeigt die Variable „Push verbunden“ in der Cloud-Instanz.
4. Ohne Auto: „Berechnung anzeigen“ mit verschiedenen Vorgaben.
5. Steuerung freigeben. Mit Auto: Vorgabe 2 kW (1-phasig), 7 kW (3-phasig), wieder 2 kW, dann 0 (Pause).
6. Erst dann mit der übergeordneten Regelung (z. B. Loxone) verbinden.

Bei Problemen: Debug-Ausgabe der Cloud-Instanz (HTTP- und Push-Meldungen, Token werden nicht angezeigt).

Ganz unten in jedem Instanz-Formular steht die installierte Version, z. B. „Easee Wallbox 1.1 (Build 36) vom 31.12.2026“. Daran sieht man, ob ein Update angekommen ist (Formular nach dem Update schließen und neu öffnen).

<a id="hilfe-ablaufzeit"></a>

## Ablaufzeit der Vorgabe

Einstellung **„Ablaufzeit“** im Bereich „Sicherheit“. Sie legt fest, was gilt, wenn Symcon ausfällt:

- **0 = kein Ablauf (Standard, empfohlen):** Die letzte Vorgabe bleibt, bis das Auto abgesteckt oder die Wallbox neu gestartet wird.
- **Mit Ablaufzeit (Minuten):** Das Modul sendet die Vorgabe rechtzeitig neu. Fällt Symcon aus, gilt nach dem Ablauf der Strom, der in Easee für den Betrieb ohne Cloud hinterlegt ist (`offlineMaxCircuitCurrent`) – ein angestecktes Auto kann dann je nach Einstellung voll laden, auch nach einer Pause.

## Gut zu wissen

- **Cloud-Abhängigkeit:** Ohne Internet oder bei einer Störung der Easee-Cloud kann das Modul nichts senden. Die Wallbox lädt dann mit der zuletzt gesendeten Vorgabe weiter (bis zum Abstecken oder bis zur eingestellten Ablaufzeit). Beim Wiederverbinden holt das Modul den Stand nach.
- **Push:** Werte kommen über den WebSocket Client sofort. Bricht die Verbindung ab, verbindet das Modul selbst neu und meldet längere Ausfälle im Log.

## Noch offen

- Ob die Wallbox 0,1-A-Schritte umsetzt (Standard: 1 A).
- Ausschalten der Steuerung mit angestecktem Auto: an der Wallbox prüfen, mit welcher Leistung es nach der 1 Minute Ablaufzeit weiterlädt.
- Anstecken bzw. Einschalten der Wallbox bei Vorgabe 0 noch einmal ausführlich prüfen.

Rückmeldungen bitte im Symcon-Forum oder als GitHub-Issue.

## Lizenz

CC BY-NC-SA 4.0 – private Nutzung ja, kommerzielle Nutzung nein (siehe `LICENSE`).

Easee ist eine Marke ihres jeweiligen Inhabers. Easee Wallbox ist ein privates Projekt und steht in keiner Verbindung zum Hersteller.
