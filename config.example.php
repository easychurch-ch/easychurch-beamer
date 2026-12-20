<?php
// Vorlage: kopieren nach config.local.php und Werte eintragen. config.local.php gehoert nicht ins Git.
// Optional: <dataDir>/pfad/ausserhalb/web</dataDir> fuer Log und Cache (Standard: Temp-Ordner des Systems).
return <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<setting>
    <pageTitle>Projektor Manager</pageTitle>
    <pageDescription>Mit dieser Seite können alle fix installierten Projektoren im Gebäude verwaltet werden.</pageDescription>
    <!-- Optional: Hinweis, wenn jemand ausserhalb von allowedIP bedienen will (z. B. Name des WLAN für Mitarbeiter) -->
    <unauthorizedHint>Um die Projektoren zu bedienen, musst du im WLAN für Mitarbeiter sein.</unauthorizedHint>
    <!-- Optional: Text der Fusszeile, z. B. die Adresse der Website -->
    <footer>www.example.ch</footer>
    <!-- Optional: Logo (img/logo.png) ausblenden, dann steht der Seitentitel da. Nur eigenstaendig; im Plugin gibt es nie ein Logo. -->
    <showLogo>true</showLogo>
    <allowedIP>192.168.,127.0.0.1,::1</allowedIP>
    <password>CHANGE-ME</password>
    <pjlinkClass>1</pjlinkClass>
    <cronDefaults>
        <timezone>Europe/Zurich</timezone>
        <allowedStartHour>23</allowedStartHour>
        <allowedEndHour>5</allowedEndHour>
        <audioSource>line-in</audioSource>
        <audioVolume>40</audioVolume>
    </cronDefaults>
    <devices>
        <beamer name="B-OG-Sitzung">
            <name>B-OG-Sitzung</name>
            <host>192.168.40.12</host>
            <password>CHANGE-ME</password>
            <audioAmplifier>
                <name>A-OG-Sitzung</name>
                <host>192.168.140.81</host>
                <protocol>linkplay</protocol>
                <minVolume>0</minVolume>
                <maxVolume>70</maxVolume>
            </audioAmplifier>
            <source>
                <code>11</code>
                <name>Computer</name>
                <display>Computer</display>
                <show>false</show>
            </source>
            <source>
                <code>21</code>
                <name>Video</name>
                <display>Video</display>
                <show>false</show>
            </source>
            <source>
                <code>22</code>
                <name>S-Video</name>
                <display>S-Video</display>
                <show>false</show>
            </source>
            <source>
                <code>31</code>
                <name>HDMI 1</name>
                <display>Chromecast</display>
                <show>true</show>
            </source>
            <source>
                <code>32</code>
                <name>HDMI 2</name>
                <display>ClickShare</display>
                <show>true</show>
            </source>
            <source>
                <code>41</code>
                <name>Viewer</name>
                <display>Viewer</display>
                <show>false</show>
            </source>
            <source>
                <code>42</code>
                <name>USB Display</name>
                <display>USB Display</display>
                <show>false</show>
            </source>
            <source>
                <code>51</code>
                <name>Netzwerk</name>
                <display>NEC Utility</display>
                <show>true</show>
            </source>
        </beamer>
        <beamer name="B-OG-Cafeteria">
            <name>B-OG-Cafeteria</name>
            <host>192.168.40.5</host>
            <password>CHANGE-ME</password>
            <audioAmplifier>
                <name>A-OG-Cafeteria</name>
                <host>192.168.60.3</host>
                <protocol>linkplay</protocol>
                <minVolume>0</minVolume>
                <maxVolume>70</maxVolume>
            </audioAmplifier>
            <source>
                <code>11</code>
                <name>Computer</name>
                <display>Computer</display>
                <show>false</show>
            </source>
            <source>
                <code>21</code>
                <name>Video</name>
                <display>Video</display>
                <show>false</show>
            </source>
            <source>
                <code>22</code>
                <name>S-Video</name>
                <display>S-Video</display>
                <show>false</show>
            </source>
            <source>
                <code>31</code>
                <name>HDMI 1</name>
                <display>Chromecast</display>
                <show>true</show>
            </source>
            <source>
                <code>32</code>
                <name>HDMI 2</name>
                <display>ClickShare</display>
                <show>true</show>
            </source>
            <source>
                <code>41</code>
                <name>Viewer</name>
                <display>Viewer</display>
                <show>false</show>
            </source>
            <source>
                <code>42</code>
                <name>USB Display</name>
                <display>USB Display</display>
                <show>false</show>
            </source>
            <source>
                <code>51</code>
                <name>Netzwerk</name>
                <display>NEC Utility</display>
                <show>true</show>
            </source>
        </beamer>
        <beamer name="B-OG-Babyraum">
            <name>B-OG-Babyraum</name>
            <host>192.168.40.4</host>
            <password>CHANGE-ME</password>
            <audioAmplifier>
                <name>A-OG-Babyraum</name>
                <host>192.168.60.1</host>
                <protocol>linkplay</protocol>
                <minVolume>0</minVolume>
                <maxVolume>70</maxVolume>
            </audioAmplifier>
            <source>
                <code>11</code>
                <name>Computer</name>
                <display>Computer</display>
                <show>false</show>
            </source>
            <source>
                <code>21</code>
                <name>Video</name>
                <display>Video</display>
                <show>false</show>
            </source>
            <source>
                <code>22</code>
                <name>S-Video</name>
                <display>S-Video</display>
                <show>false</show>
            </source>
            <source>
                <code>31</code>
                <name>HDMI 1</name>
                <display>Axing BC</display>
                <show>true</show>
            </source>
            <source>
                <code>32</code>
                <name>HDMI 2</name>
                <display>Chromecast</display>
                <show>true</show>
            </source>
            <source>
                <code>41</code>
                <name>Viewer</name>
                <display>Viewer</display>
                <show>false</show>
            </source>
            <source>
                <code>42</code>
                <name>USB Display</name>
                <display>USB Display</display>
                <show>false</show>
            </source>
            <source>
                <code>51</code>
                <name>Netzwerk</name>
                <display>NEC Utility</display>
                <show>true</show>
            </source>
        </beamer>
       <beamer name="B-EG-SaalLinks">
            <name>B-EG-SaalLinks</name>
            <host>192.168.40.13</host>
            <password>CHANGE-ME</password>
            <source>
                <code>11</code>
                <name>Computer</name>
                <display>Eingang VGA</display>
                <show>true</show>
            </source>
            <source>
                <code>21</code>
                <name>Video</name>
                <display>Video</display>
                <show>false</show>
            </source>
            <source>
                <code>22</code>
                <name>S-Video</name>
                <display>S-Video</display>
                <show>false</show>
            </source>
            <source>
                <code>31</code>
                <name>HDMI 1</name>
                <display>HDMI 1</display>
                <show>false</show>
            </source>
            <source>
                <code>32</code>
                <name>HDMI 1</name>
                <display>HDMI 1</display>
                <show>false</show>
            </source>
            <source>
                <code>41</code>
                <name>Viewer</name>
                <display>Viewer</display>
                <show>false</show>
            </source>
            <source>
                <code>42</code>
                <name>USB Display</name>
                <display>USB Display</display>
                <show>false</show>
            </source>
            <source>
                <code>51</code>
                <name>Netzwerk</name>
                <display>NEC Utility</display>
                <show>true</show>
            </source>
        </beamer>
       <beamer name="B-EG-SaalRechts">
            <name>B-EG-SaalRechts</name>
            <host>192.168.40.11</host>
            <password>CHANGE-ME</password>
            <source>
                <code>11</code>
                <name>Computer</name>
                <display>Eingang VGA</display>
                <show>true</show>
            </source>
            <source>
                <code>21</code>
                <name>Video</name>
                <display>Video</display>
                <show>false</show>
            </source>
            <source>
                <code>22</code>
                <name>S-Video</name>
                <display>S-Video</display>
                <show>false</show>
            </source>
            <source>
                <code>31</code>
                <name>HDMI 1</name>
                <display>HDMI 1</display>
                <show>false</show>
            </source>
            <source>
                <code>32</code>
                <name>HDMI 1</name>
                <display>HDMI 1</display>
                <show>false</show>
            </source>
            <source>
                <code>41</code>
                <name>Viewer</name>
                <display>Viewer</display>
                <show>false</show>
            </source>
            <source>
                <code>42</code>
                <name>USB Display</name>
                <display>USB Display</display>
                <show>false</show>
            </source>
            <source>
                <code>51</code>
                <name>Netzwerk</name>
                <display>NEC Utility</display>
                <show>true</show>
            </source>
        </beamer>
        <beamer name="B-UG-1">
            <name>B-UG-1</name>
            <host>192.168.40.3</host>
            <password>CHANGE-ME</password>
            <source>
                <code>11</code>
                <name>Computer</name>
                <display>Computer</display>
                <show>false</show>
            </source>
            <source>
                <code>21</code>
                <name>Video</name>
                <display>Video</display>
                <show>false</show>
            </source>
            <source>
                <code>22</code>
                <name>S-Video</name>
                <display>S-Video</display>
                <show>false</show>
            </source>
            <source>
                <code>31</code>
                <name>HDMI 1</name>
                <display>HDMI</display>
                <show>true</show>
            </source>
            <source>
                <code>32</code>
                <name>HDMI 2</name>
                <display>Chromecast</display>
                <show>true</show>
            </source>
            <source>
                <code>41</code>
                <name>Viewer</name>
                <display>Viewer</display>
                <show>false</show>
            </source>
            <source>
                <code>42</code>
                <name>USB Display</name>
                <display>USB Display</display>
                <show>false</show>
            </source>
            <source>
                <code>51</code>
                <name>Netzwerk</name>
                <display>NEC Utility</display>
                <show>true</show>
            </source>
        </beamer>
        <beamer name="B-UG-2">
            <name>B-UG-2</name>
            <host>192.168.40.2</host>
            <password>CHANGE-ME</password>
            <audioAmplifier>
                <name>A-UG-2</name>
                <host>192.168.60.2</host>
                <protocol>linkplay</protocol>
                <minVolume>0</minVolume>
                <maxVolume>70</maxVolume>
            </audioAmplifier>
            <source>
                <code>11</code>
                <name>Computer</name>
                <display>Computer</display>
                <show>false</show>
            </source>
            <source>
                <code>21</code>
                <name>Video</name>
                <display>Video</display>
                <show>false</show>
            </source>
            <source>
                <code>22</code>
                <name>S-Video</name>
                <display>S-Video</display>
                <show>false</show>
            </source>
            <source>
                <code>31</code>
                <name>HDMI 1</name>
                <display>HDMI</display>
                <show>true</show>
            </source>
            <source>
                <code>32</code>
                <name>HDMI 2</name>
                <display>Chromecast</display>
                <show>true</show>
            </source>
            <source>
                <code>41</code>
                <name>Viewer</name>
                <display>Viewer</display>
                <show>false</show>
            </source>
            <source>
                <code>42</code>
                <name>USB Display</name>
                <display>USB Display</display>
                <show>false</show>
            </source>
            <source>
                <code>51</code>
                <name>Netzwerk</name>
                <display>NEC Utility</display>
                <show>true</show>
            </source>
        </beamer>
    </devices>
</setting>
XML;
