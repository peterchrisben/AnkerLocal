# Testliste

Tester mit echtem Gerät: Detlev (boni127), Solarbank Max AC, Firmware 1.0.2.23, mit Anker Smart Meter, ab 22.11.2026 – Forum: https://community.symcon.de/t/anker-solix-solarbank-max-ac/144945. Penttis, Solarbank Max AC, ab 12.12.2026 – Forum: https://community.symcon.de/t/beta-ankerlocal-anker-solix-speicher-lokal-per-modbus-tcp-solarbank-max-ac-max-xe-solarbank-4-pro-x1/145011. Was nicht als „ok“ markiert ist, muss noch am echten Gerät geprüft werden. Reihenfolge von oben nach unten – erst lesen, dann schalten, dann regeln.

| Was | Wie prüfen | Wann | Status |
|---|---|---|---|
| Anlegen | Instanz anlegen: Symcon bietet nur ein neues ModBus Gateway an (bzw. eines ohne anderes Gerät), nicht das Gateway eines anderen Anker-Geräts. Kein „Datenfluss ist inkompatibel“. | geht schon ohne Gerät | ok (Build 7) – nur noch neues Gateway angeboten (Chris, 14.12.) |
| Verbindung einstellen | Unten IP eintragen, „Übernehmen“: Stehen IP und Port danach im Client Socket, die Geräte-ID im Gateway? Zeigt „Aktuell: …“ die Werte? Neuer Socket: Port von selbst 502? | geht schon ohne Gerät | ok (Chris, 16.11.) |
| Verbindung | „Verbindung prüfen“. Ergebnis nennt Modell, Akku, Betriebsart. | sobald das Gerät da ist | ok – Detlev, Max AC, 22.11.: „Anker SOLIX Solarbank Max AC, Akku 49 %, Betriebsart Benutzerdefiniert“ |
| Dauerbetrieb | Läuft die Abfrage alle 5 Sekunden über Stunden ohne Aussetzer? Debug-Fenster auf „Fehler“ achten. | erster Tag | offen |
| Stecker ziehen | Speicher vom Netz trennen: Instanz meldet nach drei Versuchen „nicht erreichbar“, es wird nichts mehr gesendet; nach dem Einstecken läuft es von selbst weiter. | erster Tag | offen |
| Schreiben über das Gateway | Kommen negative Werte richtig an (Laden = negativer Wert in Register 10071)? Zeigt sich beim Test „Laden von Hand“. | beim ersten Schalten | ok – negative Werte kommen richtig an (Detlev, 22.11.) |
| Zweiter Modbus-Teilnehmer | Geht die Abfrage noch, wenn gleichzeitig z. B. Loxone oder Home Assistant verbunden ist? | bei Gelegenheit | offen |
| Messwerte | Ladezustand, PV-Leistung, Zähler mit der Anker-App vergleichen. | Tag mit Sonne | ok – Werte in der App = Werte im Modul (Detlev, 25.11.) |
| Vorzeichen Batterieleistung | Beim Laden muss „Batterieleistung“ positiv sein, beim Entladen negativ. | beim Laden / Entladen | offen |
| Netzleistung / Hausverbrauch (Gerät) | Sind die Werte ohne Anker-Zähler 0 oder sinnvoll? | erster Tag | offen |
| Modell, Seriennummer, Firmware | Stimmen sie mit der App überein? Wird das Modell erkannt (sonst steht nur ein Kürzel da)? | erster Tag | Modell ok (Detlev, 22.11.), Firmware 1.0.2.23 gelesen (Detlev, 25.11.) – Seriennummer noch bestätigen |
| Grenzen aus der App | Ladegrenze, Entladegrenze, Notstrom-Reserve: stimmen die Werte? Bleiben sie leer, kennt die Firmware die Register nicht. | erster Tag | offen |
| Steuerung → Manuell | Häkchen „Steuerung erlauben“, Variable „Steuerung“ auf Manuell. App zeigt „Steuerung durch Drittanbieter“, „Regelung“ steht auf Pause, Speicher tut nichts. | danach | ok (Detlev, 22.11.) |
| Betriebsart-Rückmeldung | Meldet der Speicher die neue Betriebsart sofort? Debug „Rücklesen 10064“ ansehen. | dabei | offen |
| Laden von Hand | Regelung „Laden“, Ladeleistung 500 W. Lädt der Speicher mit etwa 500 W? **Wichtigster Test fürs Vorzeichen von Register 10071.** | Tag, an dem Laden geht | **ok – Vorzeichen stimmt** (Detlev, 22.11.: 500 W vorgegeben, App zeigt 500 W Laden; Penttis, 12.12.) |
| Entladen von Hand | Regelung „Entladen“, 300 W. Entlädt er? | Akku über Entladegrenze | ok (Detlev, 25.11.; Penttis, 12.12.) |
| Rücklesen der Vorgabe | Debug „Rücklesen 10071“: Meldet der Speicher die geschriebene Vorgabe zurück oder immer etwas anderes? | dabei | offen |
| Hält die Vorgabe? | Bleibt die Leistung über Minuten stehen oder fällt der Speicher von selbst zurück? (Das Modul sendet alle 30 Sekunden neu.) | dabei | offen |
| Max. Ladeleistung | Max. Ladeleistung auf 600 W, Ladeleistung 800 W → Sollleistung 600 W. | dabei | offen |
| Gerätegrenze | In der App die Höchstleistung ändern → Variable „Gerätegrenze“ folgt und begrenzt. | bei Gelegenheit | offen |
| Kleine Leistungen | 100 W, 150 W, 200 W von Hand: wie genau regelt der Speicher? Danach Mindestleistung anpassen. | bei Gelegenheit | offen |
| Netzregelung – Anzeige | Netzleistungs-Variable wählen. Zeigt das Formular Bezug/Einspeisung richtig herum? | vor dem ersten Regeln | offen |
| Netzregelung – Überschuss | Regelung „Netzregelung“ bei PV-Überschuss: Netzleistung pendelt sich um 0 W ein? Schwingt es, Regelstärke senken. | Tag mit Sonne | offen |
| Netzregelung – Bezug | Abends: entlädt er passend zum Verbrauch? | Abend | offen |
| Wirkt 10071 auf Netz- oder Batterieseite? | Bei angeschlossener PV am Speicher: Vorgabe 0 W – speist er PV ein oder lädt er? Bestimmt, ob die Vorgabe AC-Leistung oder Batterieleistung meint. | Tag mit Sonne | offen |
| Extern + Wächter | Regelung „Extern“, `ANK_SetPower($id, 500)` im Skript, dann 60 Sekunden nichts → geht auf 0 W. | bei Gelegenheit | offen – Penttis will es mit seinem Energiemanager testen |
| Zurück zu Anker | Steuerung „Anker“ → App zeigt wieder die alte Betriebsart, Speicher regelt selbst. | danach | ok – App zeigt wieder „Benutzerdefiniert“ (Detlev, 25.11.) |
| Umstellen in der App | In der App auf Drittanbieter stellen → Variable „Steuerung“ folgt, Regelung geht auf Pause. | bei Gelegenheit | offen |
| Notstrom-Reserve | Verhalten, wenn der Ladezustand unter der Reserve liegt (lädt er trotz Vorgabe aus dem Netz?). | bei Gelegenheit | offen |
| Symcon-Neustart | Speicher in „Manuell/Laden“, Symcon neu starten: Läuft es danach richtig weiter? | bei Gelegenheit | offen |
| Erkennung Solarbank / XE | Nach der ersten Abfrage: „Einrichtung“ zeigt „Erkannt: Solarbank / XE (Modell)“. Max AC / XE AC: „PV-Leistung“ und „PV-Ertrag gesamt“ verschwinden von selbst, „· ohne eigene PV-Eingänge“ steht dabei. | sobald das Gerät da ist | ok – Modell erkannt, PV-Werte von selbst abgewählt (Detlev, 22.11./25.11.) |
| Werte auswählen | Häkchen entfernen → Variable weg; Häkchen setzen → Variable wieder da mit Wert. Archivierte Variable bleibt trotz fehlendem Häkchen („archiviert – bleibt erhalten“). | geht schon ohne Gerät | offen |
| Fremd-PV-Leistung | Liefert das Register bei einer Max AC etwas (z. B. mit Smart Plug am Wechselrichter)? Sonst abwählen. | Tag mit Sonne | offen |
| Ladbare / Entladbare Leistung | Wie verhalten sich die Werte bei der Solarbank im Stillstand und unter Vorgabe? (X1: folgen der Vorgabe.) | beim ersten Schalten | offen |
| X1: Erkennung | „Erkannt: X1 (Anker SOLIX X1-H…)“, Seriennummer und Firmware lesbar (nicht verdreht)? | mit einer X1 | offen |
| X1: Werte | Netz-, PV-, Batterieleistung plausibel (nicht riesig = Wortfolge falsch)? kWh-Zähler gleich der App (nicht Faktor 10)? | mit einer X1 | offen |
| X1: Laden von Hand | 1000 W laden: lädt sie? Begrenzung auf Nennleistung? | mit einer X1 | offen |
| X1: Geräte-Wächter | Variable zeigt 1800; im Formular 600 eintragen → nach „Manuell“ zeigt sie 600. Symcon-Abfrage stoppen: fällt die X1 nach der Zeit auf Eigenverbrauch zurück? | mit einer X1 | offen |
| X1: Zurück zu Anker | Welche Betriebsart meldet die X1 danach (0, 16 oder 20)? | mit einer X1 | offen |
| Darstellungen in der App | Alle Variablen in der Symcon-App (iOS) ansehen – keine Fehlermeldung statt Wert. | erster Tag | offen |
| **Build 6:** Grenzen aus der App | Mit „Steuerung erlauben“ die Ladegrenze in Symcon z. B. auf 90 % stellen: zeigt die App danach 90 %? In der App ändern → Variable folgt (spätestens nach 60 s)? | sobald Build 6 drauf ist | ok – Notstrom-Reserve und Entladegrenze in Symcon geändert, kommen in der App an; nach Senken der Reserve gibt der Speicher ins Haus ab (Penttis, 14.12.) |
| **Build 6:** Entladegrenze bei „Manuell“ | Entladegrenze (App) auf z. B. 20 %, dann „Manuell → Entladen“: hört der Speicher bei 20 % auf? (Bestätigt, dass die App-Grenzen auch bei Fremdsteuerung gelten.) | Akku knapp über der Grenze | ok – hört bei 20 % auf (Penttis, 18.12.) |
| **Build 6:** Notstrom-Reserve | Bei eingeschalteter Reserve in der App: Reserve in Symcon ändern – kommt sie an? | bei Gelegenheit | ok (Penttis, 14.12.) |
| **Build 6:** Entladesperre | Variable (z. B. „Wallbox lädt“) als Entladesperre wählen, auf Ja: Speicher geht bei „Manuell → Entladen“ auf 0 W, Hinweis nennt die Variable. | bei Gelegenheit | offen |
| **Build 6:** Überblick | Oben steht „Akku … % (Grenzen …–… %, Reserve … %)“ passend zur App. | sofort | offen |
| **Build 8:** Bei Steuerung „Anker“ nur anzeigen | Häkchen setzen: bei „Anker“ sind Regelung, Lade-/Entladeleistung und Externe Vorgabe nicht bedienbar, bei „Manuell“ schon. Auch in der App ansehen. | sofort | offen |
| **Build 8:** Leistungen auf 0 W | Häkchen setzen, Manuell → Anker: Lade- und Entladeleistung stehen auf 0 W. Ohne Häkchen bleiben sie. | sofort | offen |
| **Build 5:** Übernehmen | Nach dem Update „Änderungen übernehmen“ (auch mit „Steuerung erlauben“): keine Meldung „unbekannte Unterparameter“, Status, Erreichbar usw. zeigen Klartext. | sofort nach dem Update | offen |
| **Build 5:** Meldung „wieder erreichbar“ | Speicher kurz vom Netz: erst Warnung „nicht erreichbar“, danach „wieder erreichbar – alles läuft wieder (unterbrochen seit …)“ im Meldungsfenster. | bei Gelegenheit | offen |

## Smart Meter Gen 2 (AnkerLocal SmartMeter)

| Was | Wie prüfen | Wann | Status |
|---|---|---|---|
| Modbus TCP in der App | Gibt es beim Zähler in der Anker-App „Modbus TCP“? Welche IP? | vor dem Anlegen | ok (Penttis, 13.12.) |
| Verbindung | Instanz mit eigenem Gateway, IP eintragen, „Verbindung prüfen“: „Anker SOLIX Smart Meter Gen 2 (dreiphasig), Leistung …“. | sofort | ok – läuft bei Penttis (dreiphasig, 13.12.) |
| Geräte-ID | Antwortet der Zähler auf Geräte-ID 1? Sonst andere ID probieren und hier eintragen. | sofort | offen |
| Vorzeichen | Bei Einspeisung muss „Leistung gesamt“ negativ sein, bei Bezug positiv. Sonst Häkchen „Vorzeichen umdrehen“ und melden. | Tag mit Sonne | offen |
| Phasen | L1 + L2 + L3 ≈ Leistung gesamt? Stimmt der Zählertyp (ein-/dreiphasig)? | sofort | offen |
| Zählerstände | Bezug / Einspeisung gesamt gleich der App (nicht Faktor 10)? | sofort | Bezug und Einspeisung gesamt positiv (Penttis, 18.12.); Vergleich mit der App schwierig, die App zeigt nur Jahreswerte |
| Spannung, Strom, Leistungsfaktor | anhaken: Spannung um 230 V, Strom plausibel, Leistungsfaktor zwischen −1 und 1? | bei Gelegenheit | offen |
| 2. Kanal | Liefert der zweite Messkanal etwas? Wofür nutzt Anker ihn? | bei Gelegenheit | offen |
| Zusammen mit dem Speicher | Stört die Abfrage des Zählers die Regelung des Speichers bei Steuerung „Anker“ nicht? | bei Gelegenheit | offen |

## Power Dock (AnkerLocal Speicher, Build 9)

| Was | Wie prüfen | Wann | Status |
|---|---|---|---|
| Erkennung | Instanz auf die IP des Power Docks (Modbus TCP in der App unter „Home Setup“): „Verbindung prüfen“ zeigt „Anker SOLIX Power Dock“. | sofort | offen – noch kein Tester |
| Werte | Ladezustand, PV, Netz, Haus mit der App vergleichen – Werte des ganzen Systems? | sofort | offen |
| Steuern | Manuell → Laden/Entladen: folgt das ganze System? | bei Gelegenheit | offen |

## P1 Meter (AnkerLocal SmartMeter, Build 9)

| Was | Wie prüfen | Wann | Status |
|---|---|---|---|
| Erkennung | „Verbindung prüfen“ zeigt „Anker SOLIX P1 Meter“, nur Leistung gesamt/Bezug/Einspeisung angehakt. | sofort | offen – noch kein Tester |
| Vorzeichen | Einspeisung negativ, Bezug positiv? | Tag mit Sonne | offen |

## Smart Plug Gen 2 (AnkerLocal SmartPlug)

| Was | Wie prüfen | Wann | Status |
|---|---|---|---|
| Firmware | Steckdose auf Firmware 0.0.8.4 oder neuer, „Modbus TCP“ in der App eingeschaltet. | vor dem Anlegen | offen |
| Verbindung | Instanz mit eigenem Gateway, IP eintragen, „Verbindung prüfen“: „Anker SOLIX Smart Plug Gen 2, eingeschaltet, … W“. | sofort | offen |
| Werte | Leistung, Energie, Temperatur mit der App vergleichen (Energie nicht Faktor 1000 daneben). | sofort | offen |
| Schalten | „Schalten erlauben“, Schalter aus/ein: schaltet die Steckdose, folgt die Variable? | sofort | offen |
| Schalten in der App | In der App schalten → Variable „Schalter“ folgt nach ein paar Sekunden. | bei Gelegenheit | offen |
