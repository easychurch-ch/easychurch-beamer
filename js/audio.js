/* Audio-Steuerung (LinkPlay). Ausgelagert aus audio.php. */
(function() {
    'use strict';

    var ESC = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
    function esc(value) {
        return String(value === null || value === undefined ? '' : value).replace(/[&<>"']/g, function(c) { return ESC[c]; });
    }

    function query(selector, root) {
        return (root || document).querySelector(selector);
    }

    function setError(card, message) {
        query('.audio-error', card).textContent = message || '';
    }

    function setBusy(card, busy) {
        card.classList.toggle('is-busy', busy);
        queryAll('button, select, input', card).forEach(function(control) {
            if (busy) {
                control.disabled = true;
            }
        });
    }

    function queryAll(selector, root) {
        return Array.prototype.slice.call((root || document).querySelectorAll(selector));
    }

    function renderCard(card, data) {
        var healthSlot = query('.audio-health-slot', card);
        var source = query('.audio-source', card);
        var sourceApply = query('.audio-source-apply', card);
        var volume = query('.audio-volume', card);
        var volumeValue = query('.audio-volume-value', card);
        var mute = query('.audio-mute', card);
        var muteIcon = query('.audio-mute-icon', card);
        var muteState = query('.audio-mute-state', card);
        var groupState = query('.audio-group-state', card);
        var ungroup = query('.audio-ungroup', card);
        var canOperate = data.online && data.allowedToOperate !== false;

        card._audioStatusData = data;
        var healthClass = 'audio-health' + (data.online ? ' online' : (data.port80Open ? ' partial' : ''));
        var healthTitle = data.online
            ? 'Port 80 und LinkPlay-API erreichbar'
            : (data.port80Open ? 'Port 80 erreichbar, LinkPlay-Status nicht lesbar' : 'Audio-Verstärker nicht erreichbar');
        healthSlot.innerHTML = '<button type="button" class="audio-health-button" title="' + esc(healthTitle) + '" aria-label="' + esc(healthTitle) + '">' +
            '<span class="' + healthClass + '"></span><span class="audio-health-bolt" aria-hidden="true">&#9889;&#65038;</span></button>';
        source.innerHTML = '';
        (data.sources || []).forEach(function(item) {
            var option = document.createElement('option');
            option.value = item.code;
            option.textContent = item.label;
            option.selected = item.code === data.currentSource;
            source.appendChild(option);
        });
        if (!source.options.length) {
            source.innerHTML = '<option>Keine Quelle verfügbar</option>';
        }
        source.disabled = !canOperate || !data.sources || !data.sources.length;
        sourceApply.disabled = source.disabled;

        volume.min = data.minVolume === undefined ? 0 : data.minVolume;
        volume.max = data.maxVolume === undefined ? 100 : data.maxVolume;
        var actualVolume = data.volume === null || data.volume === undefined ? null : Number(data.volume);
        var displayVolume = actualVolume === null
            ? 0
            : Math.max(Number(volume.min), Math.min(Number(volume.max), actualVolume));
        volume.value = displayVolume;
        volumeValue.textContent = actualVolume === null
            ? '-'
            : (actualVolume > Number(volume.max) ? actualVolume + ' % (über Maximum)' : actualVolume + ' %');
        volume.disabled = !canOperate || data.volume === null || data.volume === undefined;

        mute.checked = !!data.muted;
        mute.disabled = !canOperate;
        muteIcon.innerHTML = data.muted ? '&#128263;' : '&#128266;';
        muteState.textContent = data.muted ? 'Stumm' : 'Aktiv';

        if (!data.grouped) {
            groupState.textContent = 'Nicht gruppiert';
        } else if (data.groupRole === 'host') {
            groupState.textContent = 'Host mit ' + data.groupMemberCount + ' Mitglied(ern)';
        } else {
            groupState.textContent = 'Mitglied einer Gruppe';
        }
        ungroup.disabled = !canOperate || !data.grouped;
        setError(card, data.error || '');
    }

    function loadStatus(card) {
        if (card.classList.contains('is-busy')) {
            return;
        }
        setError(card, '');
        query('.audio-health-slot', card).innerHTML = '<span class="spinner-border audio-status-spinner text-secondary" role="status" aria-label="Audio-Status wird geladen"></span>';
        fetch('lib/get-audio-status.php?beamer=' + encodeURIComponent(card.getAttribute('data-beamer')))
            .then(function(response) { return response.json(); })
            .then(function(data) { renderCard(card, data); })
            .catch(function() { renderCard(card, { online: false, port80Open: false }); setError(card, 'Audio-Status konnte nicht geladen werden.'); });
    }

    function sendAction(card, operation, value) {
        setBusy(card, true);
        setError(card, '');
        var body = 'beamer=' + encodeURIComponent(card.getAttribute('data-beamer')) +
            '&operation=' + encodeURIComponent(operation) +
            '&value=' + encodeURIComponent(value || '');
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
        .then(function(data) { renderCard(card, data); })
        .catch(function(error) { loadStatus(card); setError(card, error.message || 'Audio-Aktion fehlgeschlagen.'); });
    }

    function showHealthModal(card) {
        var data = card._audioStatusData || {};
        query('#audioHealthModalBody').innerHTML = '<p><strong>Audio-Verstärker:</strong> ' + esc(data.name || '-') + '</p>' +
            '<p><strong>IP-Adresse:</strong> ' + esc(data.host || '-') + '</p>' +
            '<p><strong>Port 80:</strong> ' + (data.port80Open ? 'offen' : 'geschlossen') + '<br>' +
            '<strong>LinkPlay-API:</strong> ' + (data.online ? 'verfügbar' : 'nicht verfügbar') + '</p>' +
            '<p class="text-muted mb-0">Der Blitz markiert die technische Verbindungsdiagnose des Audio-Verstärkers.</p>';
        query('#audioHealthModal').classList.add('show');
        query('#audioHealthModal').setAttribute('aria-hidden', 'false');
    }

    function hideHealthModal() {
        query('#audioHealthModal').classList.remove('show');
        query('#audioHealthModal').setAttribute('aria-hidden', 'true');
    }

    document.addEventListener('DOMContentLoaded', function() {
        var cards = queryAll('.audio-card');
        var pollingInterval = null;

        function refreshStatuses() {
            if (!document.hidden) {
                cards.forEach(loadStatus);
            }
        }

        function startPolling() {
            if (pollingInterval === null) {
                pollingInterval = window.setInterval(refreshStatuses, 30000);
            }
        }

        function stopPolling() {
            if (pollingInterval !== null) {
                window.clearInterval(pollingInterval);
                pollingInterval = null;
            }
        }

        refreshStatuses();
        startPolling();
        query('#refreshAudio').addEventListener('click', refreshStatuses);
        document.addEventListener('visibilitychange', function() {
            if (document.hidden) {
                stopPolling();
            } else {
                refreshStatuses();
                startPolling();
            }
        });

        document.addEventListener('input', function(event) {
            if (event.target.classList.contains('audio-volume')) {
                query('.audio-volume-value', event.target.closest('.audio-card')).textContent = event.target.value + ' %';
            }
        });

        document.addEventListener('click', function(event) {
            var card = event.target.closest('.audio-card');
            if (!card) {
                return;
            }
            if (event.target.closest('.audio-health-button')) {
                showHealthModal(card);
            } else if (event.target.classList.contains('audio-source-apply')) {
                sendAction(card, 'source', query('.audio-source', card).value);
            } else if (event.target.classList.contains('audio-ungroup')) {
                sendAction(card, 'ungroup', '');
            }
        });

        document.addEventListener('change', function(event) {
            var card = event.target.closest('.audio-card');
            if (!card) {
                return;
            }
            if (event.target.classList.contains('audio-volume')) {
                sendAction(card, 'volume', event.target.value);
            } else if (event.target.classList.contains('audio-mute')) {
                sendAction(card, 'mute', event.target.checked ? '1' : '0');
            }
        });

        queryAll('.audio-modal-close').forEach(function(button) {
            button.addEventListener('click', hideHealthModal);
        });
        query('#audioHealthModal').addEventListener('click', function(event) {
            if (event.target === this) {
                hideHealthModal();
            }
        });
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                hideHealthModal();
            }
        });
    });
})();
