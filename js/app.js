/* Projektor-Steuerung: Seitenlogik (Status, Aktionen, Akkordeon). Ausgelagert aus index.php. */
(function() {
    "use strict";

    // Alles, was in innerHTML landet, wird maskiert; Links nur mit http(s)
    var ESC = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
    function esc(value) {
        return String(value === null || value === undefined ? '' : value).replace(/[&<>"']/g, function(c) { return ESC[c]; });
    }

    function safeUrl(url) {
        return /^https?:\/\//i.test(String(url || '')) ? esc(url) : '';
    }

    function qs(selector, root) {
        return (root || document).querySelector(selector);
    }

    function qsa(selector, root) {
        return (root || document).querySelectorAll(selector);
    }

    function spinnerHtml(text, showText) {
        var label = text || 'Status wird geladen';
        return '<span class="spinner-border beamer-status-spinner text-secondary" role="status" aria-label="' + label + '"></span>' +
            (showText ? ' <span>' + label + '</span>' : '');
    }

    function healthIndicatorHtml(data) {
        var color = 'red';
        var title = 'Port 80 und PJLink nicht erreichbar';
        var pjlinkRequired = data.stateCode === '1';
        var webError = data.webErrorStatus && data.webErrorStatus.toUpperCase() !== 'NORMAL OPERATION';
        if (data.online && data.port80Open && !webError &&
            (!pjlinkRequired || data.pjlinkPortOpen)) {
            color = 'green';
            title = pjlinkRequired
                ? 'Port 80 und PJLink-Port 4352 erreichbar'
                : 'Port 80 erreichbar; PJLink im Standby nicht erforderlich';
        } else if (webError) {
            color = 'orange';
            title = 'NEC-Webstatus: ' + data.webErrorStatus + '. Details über die Weltkugel öffnen.';
        } else if (data.port80Open || data.pjlinkPortOpen) {
            color = 'orange';
            title = pjlinkRequired
                ? 'Projektor teilweise erreichbar; PJLink-Port 4352 bei eingeschaltetem Beamer geschlossen'
                : 'Projektor teilweise erreichbar; Port 80 geschlossen';
        }
        return '<button type="button" class="beamer-health-btn" title="' + esc(title) + '" aria-label="' + esc(title) + '">' +
            '<span class="beamer-health-light ' + color + '"></span>' +
            '<span class="beamer-health-bolt" aria-hidden="true">&#9889;&#65038;</span>' +
            '</button>';
    }

    function audioHealthIndicatorHtml(data) {
        var color = 'red';
        var title = 'Audio-Verstärker nicht erreichbar';
        if (data.port80Open && data.online) {
            color = 'green';
            title = 'Port 80 und LinkPlay-API erreichbar';
        } else if (data.port80Open) {
            color = 'orange';
            title = data.port80Open
                ? 'Port 80 erreichbar, LinkPlay-Status nicht lesbar'
                : 'Audio-Verstärker teilweise erreichbar, Port 80 geschlossen';
        }
        return '<button type="button" class="beamer-health-btn beamer-audio-health-btn" title="' + esc(title) + '" aria-label="' + esc(title) + '">' +
            '<span class="beamer-health-light ' + color + '"></span>' +
            '<span class="beamer-health-bolt" aria-hidden="true">&#9889;&#65038;</span>' +
            '</button>';
    }

    function showHealthModal(row) {
        var data = row._statusData || {};
        var body = qs('#healthModalBody');
        var port80Text = data.port80Open ? 'offen' : 'geschlossen';
        var pjlinkText = data.pjlinkPortOpen ? 'offen' : 'geschlossen';
        var webError = data.webErrorStatus && data.webErrorStatus.toUpperCase() !== 'NORMAL OPERATION';
        var webErrorHint = webError && data.port80Open && safeUrl(data.webUrl)
            ? '<br><a href="' + safeUrl(data.webUrl) + '" target="_blank" rel="noopener">Details in der NEC-Weboberfläche öffnen</a>'
            : '';
        body.innerHTML = '<p><strong>Projektor:</strong> ' + esc(row.getAttribute('data-beamer')) + '</p>' +
            '<p><strong>IP-Adresse:</strong> ' + esc(data.host || '-') + '</p>' +
            '<p><strong>Port 80:</strong> ' + port80Text + '<br>' +
            '<strong>Port 4352 (PJLink):</strong> ' + pjlinkText + '</p>' +
            '<p><strong>NEC-Fehlerstatus:</strong> ' + esc(data.webErrorStatus || 'nicht gelesen') + webErrorHint + '</p>' +
            '<p><strong>Statusquelle:</strong> ' + esc(data.statusSource || 'keine') + '</p>' +
            '<p class="text-muted mb-0">Der Blitz markiert die technische Verbindungsdiagnose über die TCP-Ports des Projektors.</p>';
        qs('#healthModal').classList.add('show');
    }

    function hideHealthModal() {
        qs('#healthModal').classList.remove('show');
    }

    function showAudioHealthModal(row) {
        var data = row._audioStatusData || {};
        var body = qs('#healthModalBody');
        var port80Text = data.port80Open ? 'offen' : 'geschlossen';
        body.innerHTML = '<p><strong>Audio-Verstärker:</strong> ' + esc(data.name || '-') + '</p>' +
            '<p><strong>IP-Adresse:</strong> ' + esc(data.host || '-') + '</p>' +
            '<p><strong>Port 80:</strong> ' + port80Text + '<br>' +
            '<strong>LinkPlay-API:</strong> ' + (data.online ? 'verfügbar' : 'nicht verfügbar') + '</p>' +
            '<p class="text-muted mb-0">Der Blitz markiert die technische Verbindungsdiagnose des Audio-Verstärkers.</p>';
        qs('#healthModal').classList.add('show');
    }

    function renderAudioSection(row, data) {
        var section = qs('.beamer-audio-section', row);
        if (!section) {
            return;
        }
        row._audioStatusData = data;
        var status = qs('.beamer-audio-status', section);
        var web = qs('.beamer-audio-web', section);
        var select = qs('.beamer-audio-quelle-select', section);
        var sourceButton = qs('.beamer-audio-source-btn', section);
        var slider = qs('.beamer-volume-slider', section);
        var volumeValue = qs('.beamer-volume-value', section);

        status.innerHTML = audioHealthIndicatorHtml(data);
        var webIcon = '<span class="beamer-web-icon" aria-hidden="true">&#127760;&#65038;</span>';
        web.innerHTML = (data.port80Open && safeUrl(data.webUrl))
            ? '<a class="btn btn-primary btn-sm" href="' + safeUrl(data.webUrl) + '" target="_blank" rel="noopener" title="Audio-Weboberfläche öffnen" aria-label="Audio-Weboberfläche öffnen">' + webIcon + '</a>'
            : '<button type="button" class="btn btn-secondary btn-sm" title="Audio-Weboberfläche nicht erreichbar" aria-label="Audio-Weboberfläche nicht erreichbar" disabled>' + webIcon + '</button>';

        select.innerHTML = '';
        (data.sources || []).forEach(function(source) {
            var option = document.createElement('option');
            option.value = source.code;
            option.textContent = source.label;
            option.selected = source.code === data.currentSource;
            select.appendChild(option);
        });
        var canOperate = data.online && data.allowedToOperate !== false && select.options.length > 0;
        select.disabled = !canOperate;
        sourceButton.disabled = !canOperate;

        if (data.volume !== null && data.volume !== undefined) {
            slider.value = data.volume;
            volumeValue.textContent = data.volume + ' %';
        } else {
            volumeValue.textContent = '-';
        }
        slider.disabled = !data.online || data.allowedToOperate === false || data.volume === null;

        var groupingSwitch = qs('.beamer-grouping-switch', section);
        groupingSwitch.checked = !!data.grouped;
        groupingSwitch.disabled = !data.grouped || !data.online || data.allowedToOperate === false;

        var nowPlaying = qs('.beamer-now-playing', section);
        var hasMetadata = !!(data.title || data.artist || data.album || data.coverUrl);
        nowPlaying.hidden = !hasMetadata;
        if (hasMetadata) {
            qs('.beamer-track-title', nowPlaying).textContent = data.title || data.artist || 'Aktuelle Wiedergabe';
            qs('.beamer-track-detail', nowPlaying).textContent = [data.artist, data.album].filter(Boolean).join(' · ');
            var cover = qs('.beamer-cover', nowPlaying);
            cover.hidden = !data.coverUrl;
            if (data.coverUrl) {
                cover.src = data.coverUrl;
            } else {
                cover.removeAttribute('src');
            }
        }
    }

    function loadAudioStatus(row) {
        if (!qs('.beamer-audio-section', row)) {
            return;
        }
        qs('.beamer-audio-status', row).innerHTML = spinnerHtml('Audio-Status wird geladen');
        fetch('lib/get-audio-status.php?beamer=' + encodeURIComponent(row.getAttribute('data-beamer')))
            .then(function(response) { return response.json(); })
            .then(function(data) { renderAudioSection(row, data); })
            .catch(function() { renderAudioSection(row, { online: false, port80Open: false }); });
    }

    function sendAudioAction(row, operation, value) {
        qs('.beamer-audio-status', row).innerHTML = spinnerHtml('Audio-Einstellung wird übernommen');
        var body = 'beamer=' + encodeURIComponent(row.getAttribute('data-beamer')) +
            '&operation=' + encodeURIComponent(operation) + '&value=' + encodeURIComponent(value);
        fetch('lib/set-audio-action.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: body
        })
        .then(function(response) {
            return response.json().then(function(data) {
                if (!response.ok || data.error) {
                    throw new Error(data.error || 'Audio-Aktion fehlgeschlagen.');
                }
                return data;
            });
        })
        .then(function(data) { renderAudioSection(row, data); })
        .catch(function() { loadAudioStatus(row); });
    }

    function renderBeamerRow(row, data) {
        var statusCell = qs('.beamer-status', row);
        var actionCell = qs('.beamer-action', row);
        var quelleCell = qs('.beamer-quelle', row);
        var webCell = qs('.beamer-web', row);
        row._statusData = data;

        var webTitle = data.webErrorStatus && data.webErrorStatus.toUpperCase() !== 'NORMAL OPERATION'
            ? 'NEC-Weboberfläche öffnen und Fehlerdetails prüfen'
            : 'NEC-Weboberfläche öffnen';
        var webIcon = '<span class="beamer-web-icon" aria-hidden="true">&#127760;&#65038;</span>';
        var webIndicator = (data.port80Open && safeUrl(data.webUrl))
            ? '<a class="btn btn-primary btn-sm" href="' + safeUrl(data.webUrl) + '" target="_blank" rel="noopener" title="' + webTitle + '" aria-label="' + webTitle + '">' + webIcon + '</a>'
            : '<button type="button" class="btn btn-secondary btn-sm" title="NEC-Weboberfläche nicht erreichbar" aria-label="NEC-Weboberfläche nicht erreichbar" disabled>' + webIcon + '</button>';
        statusCell.innerHTML = healthIndicatorHtml(data);
        webCell.innerHTML = webIndicator;

        if (data.error) {
            statusCell.innerHTML = '<span class="text-danger">Fehler</span>';
            actionCell.textContent = data.error;
            quelleCell.textContent = '-';
            webCell.textContent = '-';
            return;
        }

        if (!data.online ||
            (data.statusSource !== 'web' && !data.pjlinkPortOpen)) {
            if (!data.pjlinkPortOpen) {
                actionCell.textContent = 'PJLink nicht verfügbar';
            } else {
                actionCell.textContent = 'Nicht erreichbar';
            }
            actionCell.innerHTML = '<button type="button" class="btn btn-outline-secondary btn-sm beamer-retry-btn">Erneut versuchen</button>';
            quelleCell.textContent = '-';
            return;
        }

        if (data.action) {
            var disabledAttr = data.allowedToOperate ? '' : ' disabled';
            var checkedAttr = data.stateCode === '1' ? ' checked' : '';
            var switchLabel = data.stateCode === '1' ? 'Projektor ausschalten' : 'Projektor einschalten';
            var switchTitle = data.stateCode === '1'
                ? 'Klicke hier um den Projektor auszuschalten'
                : 'Klicke hier um den Projektor einzuschalten';
            var actionMessage = data.actionMessage
                ? '<div class="small text-warning mb-1">' + esc(data.actionMessage) + '</div>'
                : '';
            actionCell.innerHTML = actionMessage + '<div class="beamer-power-switch">' +
                '<div class="form-check form-switch m-0">' +
                '<input class="form-check-input beamer-power-switch-input" type="checkbox" role="switch"' +
                ' title="' + switchTitle + '" aria-label="' + switchLabel + '"' + checkedAttr + disabledAttr + '>' +
                '</div></div>';
        } else {
            actionCell.textContent = '';
        }

        if (data.showSource && data.sources && data.sources.length) {
            var html = '<select class="form-select form-select-sm beamer-quelle-select">';
            data.sources.forEach(function(src) {
                var selected = (data.currentInput === src.code) ? ' selected' : '';
                html += '<option value="' + esc(src.code) + '"' + selected + '>' + esc(src.display) + ' [' + esc(src.name) + ']</option>';
            });
            html += '</select> <button type="button" class="btn btn-primary btn-sm beamer-quelle-btn"' +
                ' title="Ausgewählte Quelle übernehmen" aria-label="Ausgewählte Quelle übernehmen">' +
                '<span class="beamer-source-arrow" aria-hidden="true">&#10142;</span></button>';
            quelleCell.innerHTML = html;
        } else {
            quelleCell.textContent = '-';
        }

        if (data.allowedToOperate === false) {
            var alertBox = qs('#unauthorized-alert');
            if (alertBox) {
                alertBox.style.display = 'block';
            }
        }
    }

    function loadStatus(row) {
        var beamername = row.getAttribute('data-beamer');
        qs('.beamer-status', row).innerHTML = spinnerHtml('Status wird geladen');

        fetch('lib/get-status.php?beamer=' + encodeURIComponent(beamername))
            .then(function(response) { return response.json(); })
            .then(function(data) { renderBeamerRow(row, data); })
            .catch(function() { renderBeamerRow(row, { online: false }); });
    }

    function renderPowerTransition(row, label) {
        qs('.beamer-status', row).innerHTML = spinnerHtml(label + '...');
        qs('.beamer-action', row).innerHTML = '<span class="text-muted">Status wird geprüft...</span>';
        qs('.beamer-quelle', row).textContent = '-';
    }

    function pollPowerStatus(row, operation) {
        var targetState = operation === 'Ein' ? '1' : '0';
        var label = operation === 'Ein' ? 'Einschalten' : 'Ausschalten';
        var deadline = Date.now() + 60000;
        var beamername = row.getAttribute('data-beamer');

        function check() {
            fetch('lib/get-status.php?beamer=' + encodeURIComponent(beamername))
                .then(function(response) { return response.json(); })
                .then(function(data) {
                    if (data.online && data.stateCode === targetState) {
                        renderBeamerRow(row, data);
                        return;
                    }

                    if (Date.now() >= deadline) {
                        qs('.beamer-status', row).innerHTML = '<span class="text-warning">' + label + '... Status nicht bestätigt</span>';
                        qs('.beamer-action', row).innerHTML = '<button type="button" class="btn btn-outline-secondary btn-sm beamer-retry-btn">Erneut versuchen</button>';
                        qs('.beamer-quelle', row).textContent = '-';
                        return;
                    }

                    renderPowerTransition(row, label);
                    setTimeout(check, 5000);
                })
                .catch(function() {
                    if (Date.now() < deadline) {
                        renderPowerTransition(row, label);
                        setTimeout(check, 5000);
                    } else {
                        qs('.beamer-status', row).innerHTML = '<span class="text-warning">' + label + '... Status nicht bestätigt</span>';
                        qs('.beamer-action', row).innerHTML = '<button type="button" class="btn btn-outline-secondary btn-sm beamer-retry-btn">Erneut versuchen</button>';
                        qs('.beamer-quelle', row).textContent = '-';
                    }
                });
        }

        check();
    }

    function sendAction(row, operation, quelle) {
        var beamername = row.getAttribute('data-beamer');
        qs('.beamer-status', row).innerHTML = spinnerHtml('Wird ausgeführt...');

        var body = 'beamer=' + encodeURIComponent(beamername) + '&operation=' + encodeURIComponent(operation);
        if (quelle) {
            body += '&quelle=' + encodeURIComponent(quelle);
        }

        fetch('lib/set-action.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: body
        })
        .then(function(response) {
            return response.json().then(function(data) {
                if (!response.ok || data.error) {
                    throw new Error(data.details || data.error || 'PJLink-Aktion fehlgeschlagen.');
                }
                return data;
            });
        })
        .then(function(data) {
            if (operation === 'Ein' || operation === 'Aus') {
                renderPowerTransition(row, operation === 'Ein' ? 'Einschalten' : 'Ausschalten');
                pollPowerStatus(row, operation);
            } else {
                renderBeamerRow(row, data);
            }
        })
        .catch(function(error) {
            renderBeamerRow(row, { error: error.message || 'Verbindung fehlgeschlagen.' });
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        var rows = qsa('.beamer-card[data-beamer]');
        rows.forEach(function(row) {
            loadStatus(row);
            loadAudioStatus(row);
        });

        // Nach einem POST-Reload nicht erneut senden lassen
        if (window.history.replaceState) {
            window.history.replaceState(null, null, window.location.href);
        }

        var refreshButton = qs('#refresh');
        if (refreshButton) {
            refreshButton.addEventListener('click', function() { window.location.reload(); });
        }

        var accordion = qs('#floorAccordion');

        // Filter: nur eine Etage zeigen (und aufklappen) oder alle. Die Wahl bleibt im Browser gespeichert.
        var filterButtons = qsa('.floor-filter button[data-floor]');
        function applyFloorFilter(floor) {
            var section = floor === 'all' ? null : qs('#sec-' + floor);
            if (floor !== 'all' && !section) {
                floor = 'all';
            }
            filterButtons.forEach(function(button) {
                button.setAttribute('aria-pressed', button.getAttribute('data-floor') === floor ? 'true' : 'false');
            });
            qsa('.floor-section', accordion).forEach(function(item) {
                item.hidden = section !== null && item !== section;
            });
            if (section) {
                // Gewaehlte Etage aufklappen, die uebrigen zu (wie beim Anklicken im Akkordeon)
                qsa('.floor-toggle', accordion).forEach(function(button) {
                    var isSelected = section.contains(button);
                    button.setAttribute('aria-expanded', isSelected ? 'true' : 'false');
                    qs('#' + button.getAttribute('aria-controls')).hidden = !isSelected;
                });
            }
            try { if (floor === 'all') { localStorage.removeItem('pf-floor'); } else { localStorage.setItem('pf-floor', floor); } } catch (e) { /* privater Modus */ }
        }
        filterButtons.forEach(function(button) {
            button.addEventListener('click', function() { applyFloorFilter(button.getAttribute('data-floor')); });
        });
        if (filterButtons.length > 0) {
            var savedFloor = null;
            try { savedFloor = localStorage.getItem('pf-floor'); } catch (e) { /* privater Modus */ }
            if (savedFloor) {
                applyFloorFilter(savedFloor);
            }
        }

        accordion.addEventListener('click', function(evt) {
            var target = evt.target;
            var floorToggle = target.closest('.floor-toggle');
            if (floorToggle) {
                var wasExpanded = floorToggle.getAttribute('aria-expanded') === 'true';
                if (wasExpanded) {
                    floorToggle.setAttribute('aria-expanded', 'false');
                    qs('#' + floorToggle.getAttribute('aria-controls')).hidden = true;
                    return;
                }
                qsa('.floor-toggle', accordion).forEach(function(button) {
                    var isSelected = button === floorToggle;
                    button.setAttribute('aria-expanded', isSelected ? 'true' : 'false');
                    qs('#' + button.getAttribute('aria-controls')).hidden = !isSelected;
                });
                return;
            }

            var row = target.closest('.beamer-card[data-beamer]');
            if (!row) {
                return;
            }

            if (target.classList.contains('beamer-health-btn') || target.closest('.beamer-health-btn')) {
                if (target.classList.contains('beamer-audio-health-btn') || target.closest('.beamer-audio-health-btn')) {
                    showAudioHealthModal(row);
                } else {
                    showHealthModal(row);
                }
            } else if (target.classList.contains('beamer-power-switch-input')) {
                target.disabled = true;
                sendAction(row, target.checked ? 'Ein' : 'Aus');
            } else if (target.classList.contains('beamer-retry-btn')) {
                loadStatus(row);
            } else if (target.classList.contains('beamer-quelle-btn')) {
                target.disabled = true;
                var select = qs('.beamer-quelle-select', row);
                sendAction(row, 'Submit', select ? select.value : '');
            } else if (target.classList.contains('beamer-audio-source-btn') || target.closest('.beamer-audio-source-btn')) {
                var audioButton = target.closest('.beamer-audio-source-btn');
                audioButton.disabled = true;
                var audioSelect = qs('.beamer-audio-quelle-select', row);
                sendAudioAction(row, 'source', audioSelect ? audioSelect.value : '');
            }
        });

        accordion.addEventListener('input', function(evt) {
            if (evt.target.classList.contains('beamer-volume-slider')) {
                qs('.beamer-volume-value', evt.target.closest('.beamer-audio-section')).textContent = evt.target.value + ' %';
            }
        });

        accordion.addEventListener('change', function(evt) {
            if (evt.target.classList.contains('beamer-volume-slider')) {
                evt.target.disabled = true;
                var row = evt.target.closest('.beamer-card[data-beamer]');
                sendAudioAction(row, 'volume', evt.target.value);
            } else if (evt.target.classList.contains('beamer-grouping-switch')) {
                if (evt.target.checked) {
                    return;
                }
                evt.target.disabled = true;
                var groupingRow = evt.target.closest('.beamer-card[data-beamer]');
                sendAudioAction(groupingRow, 'ungroup', '');
            }
        });

        qsa('.health-modal-close').forEach(function(button) {
            button.addEventListener('click', hideHealthModal);
        });
        qs('#healthModal').addEventListener('click', function(evt) {
            if (evt.target === this) {
                hideHealthModal();
            }
        });
    });
})();
