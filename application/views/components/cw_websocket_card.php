<?php if ($this->session->userdata('isWinkeyEnabled') && $this->session->userdata('isWinkeyWebsocketEnabled')) { ?>
  <div id="winkey" class="card winkey-settings" style="margin-bottom: 10px; display: none;">
    <div class="card-header">
      <h4 style="font-size: 16px; font-weight: bold;" class="card-title">CW Web Sockets
        <span id="cwRadioLabel" class="badge text-bg-secondary">No radio selected</span>

        <div id="cw_socket_status" class="badge text-bg-danger">
          Status: Disconnected
        </div>

        <button type="button" id="toggleLogButton" onclick="window.toggleMessageLog()" class="btn btn-sm btn-outline-secondary" title="Toggle Message Log">
          <i class="fas fa-list"></i>
        </button>

        <button type="button" class="btn btn-sm btn-secondary"
          hx-get="<?php echo base_url(); ?>index.php/qso/winkeysettings"
          hx-target="#modals-here"
          hx-trigger="click"
          _="on htmx:afterOnLoad wait 10ms then add .show to #modal then add .show to #modal-backdrop"><i class="fas fa-keyboard"></i> Macros</button>

        <button type="button" class="btn btn-sm btn-secondary" onclick="window.openWinkeyRelaySettings()"><i class="fas fa-network-wired"></i> Relay</button>
      </h4>
    </div>

    <div id="modals-here"></div>

    <div class="modal fade" id="winkeyRelaySettingsModal" tabindex="-1" aria-labelledby="winkeyRelaySettingsLabel" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="winkeyRelaySettingsLabel">CW Relay Settings</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <form onsubmit="return false;">
              <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" id="winkeyRelayEnabled">
                <label class="form-check-label" for="winkeyRelayEnabled">Use Relay Server</label>
              </div>

              <div class="mb-3">
                <label for="winkeyRelayUrl" class="form-label">Relay WebSocket URL</label>
                <input type="text" class="form-control" id="winkeyRelayUrl" placeholder="wss://relay.cloudlog.org/">
              </div>

              <div class="mb-3">
                <label for="winkeyRelayToken" class="form-label">Relay Token</label>
                <input type="password" class="form-control" id="winkeyRelayToken" autocomplete="off" placeholder="Shared secret (min 8 chars)">
              </div>

              <div class="mb-2">
                <label for="winkeyRelayRoom" class="form-label">Relay Room</label>
                <input type="text" class="form-control" id="winkeyRelayRoom" placeholder="cw_room">
              </div>

              <small class="text-muted">Relay settings are stored in your user account and follow your login across devices.</small>
            </form>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            <button type="button" class="btn btn-primary" id="saveWinkeyRelaySettings">Save</button>
          </div>
        </div>
      </div>
    </div>

    <div id="winkey_buttons" class="card-body">
      <div class="row mb-3">
        <div class="col-12">
          <div class="btn-group" role="group" aria-label="CW Function Keys">
            <button type="button" id="morsekey_func1" onclick="window.morsekey_func1()" class="btn btn-warning">F1</button>
            <button type="button" id="morsekey_func2" onclick="window.morsekey_func2()" class="btn btn-warning">F2</button>
            <button type="button" id="morsekey_func3" onclick="window.morsekey_func3()" class="btn btn-warning">F3</button>
            <button type="button" id="morsekey_func4" onclick="window.morsekey_func4()" class="btn btn-warning">F4</button>
            <button type="button" id="morsekey_func5" onclick="window.morsekey_func5()" class="btn btn-warning">F5</button>
          </div>
        </div>
      </div>

      <div class="row g-2 mb-3 align-items-center">
        <div class="col-12 col-lg-4">
          <div class="d-flex align-items-center gap-2 justify-content-lg-start justify-content-center">
            <div class="form-check form-switch mb-0">
              <input class="form-check-input" type="checkbox" id="cwSidetoneEnabled">
              <label class="form-check-label" for="cwSidetoneEnabled">Speaker Sidetone</label>
            </div>
            <span id="cwSidetoneStatus" class="badge bg-secondary">Off</span>
          </div>
        </div>
        <div class="col-12 col-lg-4">
          <div class="d-flex align-items-center gap-2 justify-content-center">
            <label for="cwSidetoneFrequency" class="mb-0 fw-bold text-nowrap">Tone</label>
            <input id="cwSidetoneFrequency" type="range" class="form-range flex-grow-1" min="300" max="1000" step="10">
            <span id="cwSidetoneFrequencyValue" class="badge bg-secondary text-nowrap">600 Hz</span>
          </div>
        </div>
        <div class="col-12 col-lg-4">
          <div class="d-flex align-items-center gap-2 justify-content-center justify-content-lg-end">
            <label for="cwSidetoneVolume" class="mb-0 fw-bold text-nowrap">Volume</label>
            <input id="cwSidetoneVolume" type="range" class="form-range flex-grow-1" min="0.01" max="0.2" step="0.01">
            <span id="cwSidetoneVolumeValue" class="badge bg-secondary text-nowrap">5%</span>
          </div>
        </div>
      </div>

      <div class="row mb-3">
        <div class="col-12">
          <div class="d-flex align-items-center justify-content-center">
            <span class="me-3 fw-bold">CW Speed:</span>
            <div class="btn-group me-2" role="group" aria-label="Speed Control">
              <button id="cwSpeedDown" onclick="window.adjustCwSpeed(-1)" class="btn btn-outline-secondary btn-sm" type="button">-</button>
              <button id="cwSpeedUp" onclick="window.adjustCwSpeed(1)" class="btn btn-outline-secondary btn-sm" type="button">+</button>
            </div>
            <span id="cwSpeedDisplay" class="badge bg-info fs-6 px-3 py-2">-- WPM</span>
          </div>
        </div>
      </div>

      <div class="row mb-3">
        <div class="col-12">
          <div class="input-group">
            <input id="sendText" type="text" class="form-control" placeholder="Enter CW message..." aria-label="CW Message">
            <button onclick="window.sendMyMessage()" id="sendButton" type="button" class="btn btn-success">Send</button>
          </div>
        </div>
      </div>

      <div id="messageLogContainer" style="display: none;">
        <div class="row">
          <div class="col-12">
            <label for="messageLog" class="form-label fw-bold">Message Log:</label>
            <textarea id="messageLog" class="form-control" rows="4" readonly placeholder="WebSocket messages will appear here..."></textarea>
          </div>
        </div>
      </div>
    </div>
  </div>
<?php } ?>
