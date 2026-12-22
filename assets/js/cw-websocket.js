(function () {
    console.log('CW Websocket enabled');

    let ws = null;
    let wsRelayEnabled = false;
    let wsRelayRoom = 'cw_room';
    let wsRelayToken = '';
    let wsRelayUrl = 'wss://relay.cloudlog.org/';
    let currentCwSpeed = 20;
    let lastAnnouncedRadio = '';
    let speedRefreshTimer = null;
    let function1Name, function1Macro, function2Name, function2Macro, function3Name, function3Macro, function4Name, function4Macro, function5Name, function5Macro;

    const RELAY_STORAGE = {
        enabled: 'cloudlog.winkeyRelay.enabled',
        url: 'cloudlog.winkeyRelay.url',
        token: 'cloudlog.winkeyRelay.token',
        room: 'cloudlog.winkeyRelay.room'
    };

    function selectedCwRadioName() {
        const select = document.querySelector('select.radios');
        if (!select || !select.value || select.value === '0') {
            return '';
        }

        const option = select.options[select.selectedIndex];
        return option && option.text ? option.text.trim() : '';
    }

    function updateCwRadioLabel() {
        const label = document.getElementById('cwRadioLabel');
        if (!label) {
            return;
        }

        const name = selectedCwRadioName();
        label.textContent = name || 'No radio selected';
    }

    function announceCwRadio() {
        updateCwRadioLabel();
        const name = selectedCwRadioName();
        if (!name || name === lastAnnouncedRadio) {
            return;
        }

        lastAnnouncedRadio = name;
        sendWinkeyCommand('CWRADIO:' + name, true);
    }

    function toggleWinkeyVisibility() {
        const modeSelected = document.getElementById('mode');
        const winkeyElement = document.getElementById('winkey');
        if (!modeSelected || !winkeyElement) {
            return;
        }

        winkeyElement.style.display = modeSelected.value === 'CW' ? 'block' : 'none';
        updateCwRadioLabel();
    }

    async function loadRelaySettingsFromAccount() {
        try {
            const response = await fetch(base_url + 'index.php/qso/winkeyrelaysettings_json');
            const data = await response.json();

            if (data.status === 'ok' && data.settings) {
                wsRelayEnabled = !!data.settings.enabled;
                wsRelayUrl = data.settings.url || 'wss://relay.cloudlog.org/';
                wsRelayRoom = data.settings.room || 'cw_room';
                wsRelayToken = data.settings.token || '';
                return;
            }
        } catch (error) {
            console.error('Failed to load relay settings from account', error);
        }

        wsRelayEnabled = localStorage.getItem(RELAY_STORAGE.enabled) === '1';
        wsRelayUrl = localStorage.getItem(RELAY_STORAGE.url) || 'wss://relay.cloudlog.org/';
        wsRelayRoom = localStorage.getItem(RELAY_STORAGE.room) || 'cw_room';
        wsRelayToken = localStorage.getItem('cloudlog.winkeyRelay.token') || '';
    }

    async function saveRelaySettingsToAccount(config) {
        const payload = new URLSearchParams();
        payload.append('enabled', config.enabled ? '1' : '0');
        payload.append('url', config.url);
        payload.append('room', config.room);
        payload.append('token', config.token);

        const response = await fetch(base_url + 'index.php/qso/winkeyrelaysettings_save', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
            },
            body: payload.toString()
        });

        const data = await response.json();
        if (!response.ok || data.status !== 'ok') {
            throw new Error(data.message || 'Failed to save relay token');
        }

        wsRelayEnabled = config.enabled;
        wsRelayUrl = config.url;
        wsRelayRoom = config.room;
        wsRelayToken = config.token;

        localStorage.removeItem(RELAY_STORAGE.enabled);
        localStorage.removeItem(RELAY_STORAGE.url);
        localStorage.removeItem(RELAY_STORAGE.room);
        localStorage.removeItem(RELAY_STORAGE.token);
    }

    function getRelayConfig() {
        return {
            enabled: wsRelayEnabled,
            url: wsRelayUrl,
            token: wsRelayToken,
            room: wsRelayRoom
        };
    }

    function setSocketStatus(text, className) {
        const statusBadge = document.getElementById('cw_socket_status');
        if (!statusBadge) {
            return;
        }

        statusBadge.className = className;
        statusBadge.innerHTML = text;
    }

    function getTransportLabel() {
        return wsRelayEnabled ? 'Relay' : 'Direct';
    }

    window.openWinkeyRelaySettings = function () {
        const config = getRelayConfig();
        const enabledField = document.getElementById('winkeyRelayEnabled');
        const urlField = document.getElementById('winkeyRelayUrl');
        const tokenField = document.getElementById('winkeyRelayToken');
        const roomField = document.getElementById('winkeyRelayRoom');

        if (enabledField) {
            enabledField.checked = config.enabled;
        }
        if (urlField) {
            urlField.value = config.url;
        }
        if (tokenField) {
            tokenField.value = config.token;
        }
        if (roomField) {
            roomField.value = config.room;
        }

        const modalEl = document.getElementById('winkeyRelaySettingsModal');
        if (modalEl) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    };

    async function saveWinkeyRelaySettings() {
        const enabledField = document.getElementById('winkeyRelayEnabled');
        const urlField = document.getElementById('winkeyRelayUrl');
        const tokenField = document.getElementById('winkeyRelayToken');
        const roomField = document.getElementById('winkeyRelayRoom');

        const config = {
            enabled: enabledField ? enabledField.checked : false,
            url: urlField ? urlField.value.trim() : '',
            token: tokenField ? tokenField.value.trim() : '',
            room: roomField ? roomField.value.trim() : 'cw_room'
        };

        if (config.enabled) {
            if (!config.url.startsWith('ws://') && !config.url.startsWith('wss://')) {
                alert('Relay URL must start with ws:// or wss://');
                return;
            }

            if (config.token.length < 8) {
                alert('Relay token must be at least 8 characters');
                return;
            }

            if (config.room === '') {
                alert('Relay room is required');
                return;
            }
        }

        if (config.room === '') {
            config.room = 'cw_room';
        }

        try {
            await saveRelaySettingsToAccount(config);
        } catch (error) {
            alert(error.message || 'Failed to save relay settings');
            return;
        }

        const modalEl = document.getElementById('winkeyRelaySettingsModal');
        if (modalEl) {
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        }

        logMessage('Relay settings saved');
        connectWebSocket();
    }

    function connectWebSocket() {
        if (ws !== null) {
            ws.close();
        }

        const relayConfig = getRelayConfig();
        wsRelayEnabled = relayConfig.enabled;
        wsRelayRoom = relayConfig.room || 'cw_room';
        wsRelayUrl = relayConfig.url || 'wss://relay.cloudlog.org/';
        wsRelayToken = relayConfig.token || '';

        if (wsRelayEnabled) {
            if ((!wsRelayUrl.startsWith('ws://') && !wsRelayUrl.startsWith('wss://')) || wsRelayToken.length < 8) {
                setSocketStatus('Status: Relay Config Error', 'badge bg-danger');
                logMessage('Relay settings are invalid. Open Relay settings to fix URL/token.');
                return;
            }
        }

        const wsUrl = wsRelayEnabled
            ? wsRelayUrl
            : `ws://localhost:8181?chatRoom=${encodeURIComponent(wsRelayRoom)}`;

        setSocketStatus('Status: Connecting (' + getTransportLabel() + ')', 'badge bg-warning text-dark');
        logMessage('Connecting to ' + wsUrl);

        ws = new WebSocket(wsUrl);

        ws.onopen = function () {
            if (wsRelayEnabled) {
                const joinMessage = {
                    op: 'join',
                    token: wsRelayToken,
                    role: 'browser',
                    rooms: [wsRelayRoom]
                };

                ws.send(JSON.stringify(joinMessage));
                setSocketStatus('Status: Authenticating (Relay)', 'badge bg-warning text-dark');
                logMessage('Sent relay join request for room: ' + wsRelayRoom);
            } else {
                setSocketStatus('Status: Connected (Direct)', 'badge bg-success');
                logMessage('Connected to WebSocket server in room: ' + wsRelayRoom);
                announceCwRadio();
                setTimeout(getCwSpeed, 1000);
            }
        };

        ws.onclose = function () {
            setSocketStatus('Status: Disconnected (' + getTransportLabel() + ')', 'badge bg-secondary');
            logMessage('Disconnected from WebSocket server');
            lastAnnouncedRadio = '';
            ws = null;
        };

        ws.onerror = function (error) {
            setSocketStatus('Status: Error', 'badge bg-danger');
            logMessage('WebSocket Error: ' + error);
        };

        ws.onmessage = function (event) {
            let message = event.data;

            if (wsRelayEnabled) {
                try {
                    const relayMessage = JSON.parse(event.data);
                    if (relayMessage && relayMessage.op === 'joined') {
                        setSocketStatus('Status: Connected (Relay)', 'badge bg-success');
                        logMessage('Relay joined room: ' + wsRelayRoom);
                        announceCwRadio();
                        setTimeout(getCwSpeed, 1000);
                        return;
                    }

                    if (relayMessage && relayMessage.op === 'frame') {
                        if (relayMessage.room !== wsRelayRoom) {
                            return;
                        }

                        message = relayMessage.data;
                    } else if (relayMessage && relayMessage.op === 'error') {
                        setSocketStatus('Status: Relay Error', 'badge bg-danger');
                        logMessage('Relay error: ' + (relayMessage.message || 'unknown'));
                        return;
                    }
                } catch (e) {
                    // Keep compatibility with plain text payloads.
                }
            }

            logMessage('Received: ' + message);

            if (message.startsWith('CWSPEED SET:')) {
                const match = message.match(/CWSPEED SET: (\d+) WPM/);
                if (match) {
                    updateSpeedDisplay(parseInt(match[1], 10));
                }
            } else if (message.startsWith('CWSPEED:')) {
                const match = message.match(/CWSPEED: (\d+) WPM/);
                if (match) {
                    updateSpeedDisplay(parseInt(match[1], 10));
                }
            }
        };
    }

    function sendRawCommand(command) {
        if (wsRelayEnabled) {
            ws.send(JSON.stringify({
                op: 'frame',
                room: wsRelayRoom,
                data: command
            }));
        } else {
            ws.send(command);
        }

        logMessage('Sent: ' + command);
    }

    function sendWinkeyCommand(command, quiet) {
        if (!ws || ws.readyState !== WebSocket.OPEN) {
            if (!quiet) {
                alert('Please connect to the WebSocket server first');
            }
            return;
        }

        if (!command.startsWith('CWRADIO:')) {
            const name = selectedCwRadioName();
            if (name) {
                lastAnnouncedRadio = name;
                sendRawCommand('CWRADIO:' + name);
            }
        }

        sendRawCommand(command);
    }

    function logMessage(message) {
        const messageLog = document.getElementById('messageLog');
        if (!messageLog) {
            return;
        }
        messageLog.value += message + '\n';
        messageLog.scrollTop = messageLog.scrollHeight;
    }

    function sendMacro(textToSend) {
        sendWinkeyCommand('CW:' + textToSend, false);
        if (window.cloudlogCwSidetone) {
            window.cloudlogCwSidetone.playText(textToSend, currentCwSpeed || 20);
        }
    }

    window.morsekey_func1 = function () {
        sendMacro(UpdateMacros(function1Macro));
    };
    window.morsekey_func2 = function () {
        sendMacro(UpdateMacros(function2Macro));
    };
    window.morsekey_func3 = function () {
        sendMacro(UpdateMacros(function3Macro));
    };
    window.morsekey_func4 = function () {
        sendMacro(UpdateMacros(function4Macro));
    };
    window.morsekey_func5 = function () {
        sendMacro(UpdateMacros(function5Macro));
    };

    function UpdateMacros(macrotext) {
        const callField = document.getElementById('callsign');
        const rstField = document.getElementById('rst_sent');
        const CALL = callField ? callField.value.toUpperCase() : '';
        const RSTS = rstField ? rstField.value : '';
        let newString = String(macrotext || '');
        newString = newString.replace(/\[MYCALL\]/g, my_call);
        newString = newString.replace(/\[CALL\]/g, CALL);
        newString = newString.replace(/\[RSTS\]/g, RSTS);
        return newString;
    }

    function getMacros() {
        fetch(base_url + 'index.php/qso/cwmacros_json')
            .then(response => response.json())
            .then(data => {
                function1Name = data.function1_name;
                function1Macro = data.function1_macro;
                function2Name = data.function2_name;
                function2Macro = data.function2_macro;
                function3Name = data.function3_name;
                function3Macro = data.function3_macro;
                function4Name = data.function4_name;
                function4Macro = data.function4_macro;
                function5Name = data.function5_name;
                function5Macro = data.function5_macro;

                const buttons = [
                    ['morsekey_func1', 'F1', function1Name],
                    ['morsekey_func2', 'F2', function2Name],
                    ['morsekey_func3', 'F3', function3Name],
                    ['morsekey_func4', 'F4', function4Name],
                    ['morsekey_func5', 'F5', function5Name]
                ];
                buttons.forEach(function (entry) {
                    const button = document.getElementById(entry[0]);
                    if (button) {
                        button.textContent = entry[1] + ' (' + entry[2] + ')';
                    }
                });
            });
    }

    window.sendMyMessage = function () {
        const sendTextEl = document.getElementById('sendText');
        const message = sendTextEl ? sendTextEl.value : '';
        if (message.trim() === '') {
            alert('Please enter a message');
            return;
        }

        sendWinkeyCommand('CW:' + message, false);
        if (window.cloudlogCwSidetone) {
            window.cloudlogCwSidetone.playText(message, currentCwSpeed || 20);
        }

        sendTextEl.value = '';
        setTimeout(function () { sendTextEl.focus(); }, 0);
    };

    window.adjustCwSpeed = function (change) {
        if (ws === null) {
            alert('Please connect to WebSocket first');
            return;
        }

        const newSpeed = Math.max(5, Math.min(99, currentCwSpeed + change));
        if (newSpeed !== currentCwSpeed) {
            sendWinkeyCommand('CWSPEED:' + newSpeed, false);
            setTimeout(getCwSpeed, 500);
        }
    };

    function getCwSpeed() {
        if (ws === null) {
            return;
        }

        sendWinkeyCommand('GETCWSPEED', true);
    }

    function updateSpeedDisplay(speed) {
        currentCwSpeed = speed;
        const speedDisplay = document.getElementById('cwSpeedDisplay');
        if (speedDisplay) {
            speedDisplay.textContent = speed + ' WPM';
        }
    }

    window.closeModal = function () {
        var container = document.getElementById("modals-here");
        var backdrop = document.getElementById("modal-backdrop");
        var modal = document.getElementById("modal");

        if (!container || !backdrop || !modal) {
            return;
        }

        modal.classList.remove("show");
        backdrop.classList.remove("show");

        getMacros();

        setTimeout(function () {
            if (backdrop.parentNode) {
                backdrop.parentNode.removeChild(backdrop);
            }
            if (modal.parentNode) {
                modal.parentNode.removeChild(modal);
            }
        }, 200);
    };

    window.toggleMessageLog = function () {
        const logContainer = document.getElementById('messageLogContainer');
        const toggleButton = document.getElementById('toggleLogButton');
        if (!logContainer || !toggleButton) {
            return;
        }

        if (logContainer.style.display === 'none') {
            logContainer.style.display = 'block';
            toggleButton.innerHTML = '<i class="fas fa-eye-slash"></i>';
            toggleButton.title = 'Hide Message Log';
        } else {
            logContainer.style.display = 'none';
            toggleButton.innerHTML = '<i class="fas fa-list"></i>';
            toggleButton.title = 'Show Message Log';
        }
    };

    document.addEventListener('DOMContentLoaded', function () {
        toggleWinkeyVisibility();

        const modeSelected = document.getElementById('mode');
        if (modeSelected) {
            modeSelected.addEventListener('change', toggleWinkeyVisibility);
        }

        const sendTextElement = document.getElementById('sendText');
        if (sendTextElement) {
            sendTextElement.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    sendMyMessage();
                }
            });
        }

        const saveRelayButton = document.getElementById('saveWinkeyRelaySettings');
        if (saveRelayButton) {
            saveRelayButton.addEventListener('click', saveWinkeyRelaySettings);
        }

        if (window.jQuery) {
            window.jQuery('.radios').on('change', function () {
                updateCwRadioLabel();
                announceCwRadio();
                if (speedRefreshTimer) {
                    clearTimeout(speedRefreshTimer);
                }
                speedRefreshTimer = setTimeout(getCwSpeed, 300);
            });
        }

        document.addEventListener('keydown', function (event) {
            const mode = document.getElementById('mode');
            if (!mode || mode.value !== 'CW') {
                return;
            }

            if (event.key === 'F1') {
                event.preventDefault();
                morsekey_func1();
            } else if (event.key === 'F2') {
                event.preventDefault();
                morsekey_func2();
            } else if (event.key === 'F3') {
                event.preventDefault();
                morsekey_func3();
            } else if (event.key === 'F4') {
                event.preventDefault();
                morsekey_func4();
            } else if (event.key === 'F5') {
                event.preventDefault();
                morsekey_func5();
            }
        });

        getMacros();
        loadRelaySettingsFromAccount().finally(function () {
            connectWebSocket();
        });
    });
})();
