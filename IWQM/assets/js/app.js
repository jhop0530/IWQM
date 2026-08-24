let map;
let baseLayer = null;
let markers = [];
let markerByStationId = {};
let irrigationLayer = null;
let latestData = [];
let stationData = [];
let selectedStationId = null;
let currentMapStyle = localStorage.getItem('iwqmMapStyle') || 'satellite';
let dashboardRefreshTimer = null;
let historyRefreshTimer = null;
let dashboardLoading = false;
let historyLoading = false;
let lastSeenTransmissionLogId = null;
let dashboardNotificationsReady = false;
const DATA_REFRESH_INTERVAL_MS = 5000;
const IWQM_BASE_PATH = String(window.IWQM_BASE_PATH || '').replace(/\/+$/, '');
const IWQM_SENSOR_API_BASE = String(window.IWQM_SENSOR_API_BASE || '').replace(/\/+$/, '');

function apiUrl(path){
  return `${IWQM_BASE_PATH}/api/${String(path || '').replace(/^\/+/, '')}`;
}

function hasExternalSensorApi(){
  return /^https:\/\//i.test(IWQM_SENSOR_API_BASE) && !/REPLACE_WITH_YOUR_WORKER_SUBDOMAIN/i.test(IWQM_SENSOR_API_BASE);
}

function sensorApiUrl(path){
  return `${IWQM_SENSOR_API_BASE}/api/${String(path || '').replace(/^\/+/, '')}`;
}

const MAP_STYLES = {
  street: {
    url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
    options: {maxZoom: 19, attribution: '&copy; OpenStreetMap contributors'}
  },
  light: {
    url: 'https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png',
    options: {maxZoom: 20, subdomains: 'abcd', attribution: '&copy; OpenStreetMap contributors &copy; CARTO'}
  },
  dark: {
    url: 'https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png',
    options: {maxZoom: 20, subdomains: 'abcd', attribution: '&copy; OpenStreetMap contributors &copy; CARTO'}
  },
  satellite: {
    url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
    options: {maxZoom: 19, attribution: 'Tiles &copy; Esri'}
  }
};

const IRRIGATION_MAP_CENTER = [15.4672, 120.5434];
const IRRIGATION_FOCUS_BOUNDS = [[15.4568, 120.5182], [15.4796, 120.5665]];
const CONVEYANCE_CANAL_LABEL = 'Tarlac North Main Canal local irrigation route';
const CONVEYANCE_CANAL_LENGTH = '5.88 km';
const IRRIGATION_ROUTE = [
  [15.463336,120.52261], [15.464182,120.52437], [15.464377,120.524902], [15.464497,120.525237],
  [15.464527,120.525632], [15.464472,120.526118], [15.464354,120.526456], [15.463419,120.527818],
  [15.462098,120.529544], [15.461638,120.530021], [15.460819,120.53068], [15.460278,120.531111],
  [15.459902,120.531536], [15.459531,120.532219], [15.459067,120.533588], [15.458728,120.534519],
  [15.458583,120.535298], [15.458592,120.535822], [15.458766,120.536778], [15.458855,120.537317],
  [15.458903,120.537626], [15.458854,120.538652], [15.458743,120.540085], [15.45866,120.541264],
  [15.45866,120.541813], [15.458709,120.542121], [15.458858,120.54264], [15.459229,120.543227],
  [15.460112,120.543969], [15.461956,120.545152], [15.464279,120.546759], [15.465638,120.547912],
  [15.466087,120.548648], [15.466417,120.549672], [15.466663,120.550274], [15.467104,120.550783],
  [15.468867,120.55148], [15.470599,120.552052], [15.472429,120.552757], [15.47297,120.553185],
  [15.473374,120.553728], [15.47367,120.55447], [15.473752,120.555496], [15.473622,120.556185],
  [15.472985,120.557417], [15.472794,120.557993], [15.472832,120.558799], [15.473031,120.559614],
  [15.473522,120.560405], [15.474484,120.561043], [15.475262,120.561331], [15.476224,120.561801],
  [15.476815,120.562534], [15.477231,120.56323], [15.477591,120.564101]
];
const IRRIGATION_LABEL_POINTS = {
  tdd: [15.462850, 120.521600]
};

const DEFAULT_STATION_MAP_COORDS = {
  1: [15.463950, 120.524100],
  2: [15.473192, 120.553472],
  3: [15.476815, 120.562534]
};

const FALLBACK_MAP_STATIONS = [
  {
    station_id: 1,
    station_code: 'ST-001',
    station_name: 'Station 1',
    area_name: 'TDD Intake / Conveyance Canal',
    zone_name: 'Tarlac North Main Canal',
    latitude: DEFAULT_STATION_MAP_COORDS[1][0],
    longitude: DEFAULT_STATION_MAP_COORDS[1][1],
    node_status: 'Active',
    signal_status: 'Stable',
    fallback_status: 'Good'
  },
  {
    station_id: 2,
    station_code: 'ST-002',
    station_name: 'Station 2',
    area_name: 'Conveyance Canal Outlet / North Main Canal Connection',
    zone_name: 'Tarlac North Main Canal',
    latitude: DEFAULT_STATION_MAP_COORDS[2][0],
    longitude: DEFAULT_STATION_MAP_COORDS[2][1],
    node_status: 'Active',
    signal_status: 'Stable',
    fallback_status: 'Warning'
  }
];

function isInsideBounds(coords, bounds){
  const lat = Number(coords?.[0]);
  const lng = Number(coords?.[1]);
  if(!Number.isFinite(lat) || !Number.isFinite(lng)) return false;
  return lat >= bounds[0][0] && lat <= bounds[1][0] && lng >= bounds[0][1] && lng <= bounds[1][1];
}

function getStationMapCoords(station){
  const dbCoords = [Number(station?.latitude), Number(station?.longitude)];
  if(isInsideBounds(dbCoords, IRRIGATION_FOCUS_BOUNDS)){
    return dbCoords;
  }

  const stationId = Number(station?.station_id);
  if(DEFAULT_STATION_MAP_COORDS[stationId]){
    return DEFAULT_STATION_MAP_COORDS[stationId];
  }

  return dbCoords;
}

function getMapStationsForDisplay(){
  const merged = Array.isArray(stationData) ? stationData.map(station => ({...station})) : [];
  FALLBACK_MAP_STATIONS.forEach(fallback => {
    const existingIndex = merged.findIndex(station => Number(station.station_id) === Number(fallback.station_id));
    if(existingIndex === -1){
      merged.push({...fallback});
    }else{
      merged[existingIndex] = {
        ...fallback,
        ...merged[existingIndex],
        station_name: merged[existingIndex].station_name || fallback.station_name,
        station_code: merged[existingIndex].station_code || fallback.station_code,
        area_name: merged[existingIndex].area_name || fallback.area_name,
        zone_name: merged[existingIndex].zone_name || fallback.zone_name,
        latitude: isInsideBounds([Number(merged[existingIndex].latitude), Number(merged[existingIndex].longitude)], IRRIGATION_FOCUS_BOUNDS)
          ? merged[existingIndex].latitude
          : fallback.latitude,
        longitude: isInsideBounds([Number(merged[existingIndex].latitude), Number(merged[existingIndex].longitude)], IRRIGATION_FOCUS_BOUNDS)
          ? merged[existingIndex].longitude
          : fallback.longitude
      };
    }
  });
  return merged;
}

const STATUS_PRIORITY = {Good: 1, Warning: 2, Critical: 3};

function normalizeStatus(status){
  const value = String(status || '').trim();
  return STATUS_PRIORITY[value] ? value : 'Good';
}

function deriveOverallStatusFromRow(row = {}){
  const statuses = [
    row?.ph_status,
    row?.temperature_status,
    row?.turbidity_status,
    row?.tds_status,
    row?.overall_status,
    row?.fallback_status,
    row?.status
  ].map(normalizeStatus);

  if(statuses.includes('Critical')) return 'Critical';
  if(statuses.includes('Warning')) return 'Warning';
  return 'Good';
}

function parameterBadge(label, status){
  const normalized = normalizeStatus(status);
  return `<span class="parameter-badge ${normalized}"><strong>${esc(label)}</strong><em>${esc(normalized)}</em></span>`;
}

function parameterBadgeRow(row = {}){
  return `<div class="parameter-badge-row">
    ${parameterBadge('pH', row?.ph_status || 'Good')}
    ${parameterBadge('Temp', row?.temperature_status || 'Good')}
    ${parameterBadge('Turbidity', row?.turbidity_status || 'Good')}
    ${parameterBadge('TDS', row?.tds_status || 'Good')}
  </div>`;
}

function metricStatus(value, status, unit = ''){
  const normalized = normalizeStatus(status);
  const suffix = unit ? ` ${unit}` : '';
  return `<div class="metric-status"><span class="metric-value">${peso(value)}${suffix}</span><span class="metric-state-badge ${normalized}">${esc(normalized)}</span></div>`;
}

function getStationStatusForMarker(station){
  const latest = latestByStation(station.station_id);
  return deriveOverallStatusFromRow(latest || station || {});
}

const peso = value => value === null || value === undefined || value === '' ? '--' : value;
const fmt = value => value ? new Date(value.replace(' ', 'T')).toLocaleString() : '--';
const esc = value => String(value ?? '').replace(/[&<>'"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));

function statusBadge(status){
  return `<span class="status ${esc(status)}">${esc(status)}</span>`;
}

function markerColor(status){
  const normalized = String(status || 'Good').toLowerCase();
  if(normalized === 'critical') return '#d94343';
  if(normalized === 'warning') return '#d69a09';
  return '#1f9d55';
}

function makeIcon(status, stationName = ''){
  const color = markerColor(status);
  const normalized = String(status || 'Good').toLowerCase();
  const safeName = esc(stationName || 'Station');
  const glow = normalized === 'critical'
    ? 'rgba(255,36,63,.48)'
    : normalized === 'warning'
      ? 'rgba(214,154,9,.38)'
      : 'rgba(31,157,85,.36)';

  return L.divIcon({
    className: 'iwqm-visible-marker-icon',
    html: `
      <div class="iwqm-map-pin-wrapper ${normalized}" style="--pin-color:${color}; --pin-glow:${glow};">
        <span class="iwqm-map-pin-ring"></span>
        <span class="iwqm-map-pin-ring iwqm-map-pin-ring-two"></span>
        <span class="iwqm-map-pin-shadow"></span>
        <span class="iwqm-map-pin-head"><span></span></span>
        <span class="iwqm-map-pin-tip"></span>
        <span class="iwqm-map-pin-alert">!</span>
        <span class="iwqm-map-pin-label">${safeName}</span>
      </div>
    `,
    iconSize: [170, 112],
    iconAnchor: [35, 76],
    popupAnchor: [0, -72]
  });
}


function makeAlwaysVisibleIcon(status, stationName = ''){
  const normalized = String(status || 'Good').toLowerCase();
  const color = markerColor(status);
  const safeName = esc(stationName || 'Station');
  const critical = normalized === 'critical';
  const warning = normalized === 'warning';
  const labelBg = critical ? 'rgba(217,67,67,.95)' : warning ? 'rgba(214,154,9,.95)' : 'rgba(31,157,85,.95)';

  return L.divIcon({
    className: 'station-pin-always-icon',
    html: `
      <div class="station-pin-always ${normalized}" style="--pin-color:${color};--pin-label-bg:${labelBg};">
        <span class="station-pin-always-pulse"></span>
        <span class="station-pin-always-pulse station-pin-always-pulse-2"></span>
        <svg class="station-pin-always-svg" viewBox="0 0 64 92" aria-hidden="true">
          <path class="station-pin-always-path" d="M32 3C17.1 3 5 15.1 5 30c0 20.9 27 58 27 58s27-37.1 27-58C59 15.1 46.9 3 32 3z" fill="${color}" stroke="#ffffff" stroke-width="7" stroke-linejoin="round"/>
          <circle cx="32" cy="30" r="11" fill="#ffffff" opacity=".96"/>
          <circle cx="32" cy="30" r="5" fill="${color}" opacity=".35"/>
        </svg>
        <span class="station-pin-always-shadow"></span>
        <span class="station-pin-always-alert">!</span>
        <span class="station-pin-always-label">${safeName}</span>
      </div>
    `,
    iconSize: [118, 74],
    iconAnchor: [20, 57],
    popupAnchor: [0, -55]
  });
}

function withCacheBuster(url){
  const separator = url.includes('?') ? '&' : '?';
  return `${url}${separator}_=${Date.now()}`;
}

async function getJSON(url, options = {}){
  const requestOptions = {
    ...options,
    cache: 'no-store',
    credentials: 'same-origin',
    headers: {
      'Cache-Control': 'no-cache',
      'Accept': 'application/json',
      ...(options.headers || {})
    }
  };

  const res = await fetch(url, requestOptions);
  const contentType = String(res.headers.get('content-type') || '').toLowerCase();
  const text = await res.text();

  if(!contentType.includes('application/json')){
    const looksLikeLogin = /<form[^>]+method=["']?post|welcome back|sign in/i.test(text);
    const looksLikeByetChallenge = /\/aes\.js|toNumbers\(|slowAES|document\.cookie/i.test(text);
    const looksLikeHtml = /<!doctype html|<html|<script/i.test(text);
    if(looksLikeLogin){
      throw new Error('Session expired. Please sign in again, then refresh the page.');
    }
    if(looksLikeByetChallenge){
      throw new Error(`ByetHost JavaScript protection intercepted the API request (HTTP ${res.status}). The request did not return IWQM JSON.`);
    }
    if(looksLikeHtml){
      throw new Error(`API returned HTML instead of JSON (HTTP ${res.status}). Check the API URL/server configuration.`);
    }
  }

  let data;
  try{
    data = text ? JSON.parse(text) : {};
  }catch(error){
    throw new Error(`Invalid API response (HTTP ${res.status}): ${text.slice(0, 160) || 'empty response'}`);
  }

  if(!res.ok || data.ok === false){
    throw new Error(data.message || `Request failed with HTTP ${res.status}`);
  }
  return data;
}

function setApiConnectionState(state, message){
  const el = document.getElementById('apiConnectionState');
  if(!el) return;
  el.className = `api-connection-state ${state}`;
  el.textContent = message;
}

function setTextById(id, value){
  const el = document.getElementById(id);
  if(el) el.textContent = value;
  return el;
}

function formatRecentUpdate(value){
  if(!value) return '--';
  const parsed = new Date(String(value).replace(' ', 'T'));
  return Number.isNaN(parsed.getTime()) ? value : parsed.toLocaleTimeString([], {hour:'numeric', minute:'2-digit', second:'2-digit'});
}

function setKpiStatus(id, status){
  const el = document.getElementById(id);
  if(!el) return;
  const normalized = normalizeStatus(status);
  el.className = `kpi-status-badge ${normalized}`;
  el.textContent = normalized;
}

function updateReadingKpis(stationId){
  const row = latestByStation(stationId) || latestData[0] || null;
  const updatedText = row ? `Updated: ${formatRecentUpdate(row.received_at)}` : 'Updated: --';
  setTextById('kpiPhReading', row ? `${peso(row.ph_value)}` : '--');
  setTextById('kpiTemperatureReading', row ? `${peso(row.temperature_value)} °C` : '--');
  setTextById('kpiTurbidityReading', row ? `${peso(row.turbidity_value)} NTU` : '--');
  setTextById('kpiTdsReading', row ? `${peso(row.tds_value)} ppm` : '--');
  setKpiStatus('kpiPhStatus', row?.ph_status || 'Good');
  setKpiStatus('kpiTemperatureStatus', row?.temperature_status || 'Good');
  setKpiStatus('kpiTurbidityStatus', row?.turbidity_status || 'Good');
  setKpiStatus('kpiTdsStatus', row?.tds_status || 'Good');
  setTextById('kpiPhUpdated', updatedText);
  setTextById('kpiTemperatureUpdated', updatedText);
  setTextById('kpiTurbidityUpdated', updatedText);
  setTextById('kpiTdsUpdated', updatedText);
}

function showTransmissionNotification(transmission){
  const stationLabel = transmission.station_code || transmission.station_name || 'A device';
  const timeLabel = transmission.created_at ? formatRecentUpdate(transmission.created_at) : 'just now';
  const status = String(transmission.status || '').toLowerCase();

  if(status === 'attempt'){
    showMessage(`${stationLabel} is trying to send a reading (${timeLabel}).`, 'info');
    return;
  }
  if(status === 'success'){
    showMessage(`New reading received from ${stationLabel} (${timeLabel}).`, 'success');
    return;
  }
  if(status === 'error' || status === 'failed'){
    showMessage(`${stationLabel} reading attempt needs attention: ${transmission.message || 'Transmission error.'}`, 'warning');
    return;
  }
  showMessage(`${stationLabel} transmission update: ${transmission.message || 'Activity detected.'}`, 'info');
}

function handleTransmissionNotifications(transmissions){
  const list = Array.isArray(transmissions) ? transmissions : [];
  if(!list.length) return;
  if(lastSeenTransmissionLogId === null){
    lastSeenTransmissionLogId = Number(list[list.length - 1]?.log_id || 0) || null;
    return;
  }
  const unseen = list.filter(item => Number(item?.log_id || 0) > Number(lastSeenTransmissionLogId || 0));
  if(!unseen.length) return;
  unseen.sort((a,b) => Number(a.log_id || 0) - Number(b.log_id || 0)).forEach(showTransmissionNotification);
  lastSeenTransmissionLogId = Number(unseen[unseen.length - 1]?.log_id || lastSeenTransmissionLogId || 0) || lastSeenTransmissionLogId;
}

function isByetHostMode(){
  return window.IWQM_BYETHOST_MODE === true;
}

function ensureUiPopupLayer(){
  let toastHost = document.getElementById('iwqmToastHost');
  if(!toastHost){
    toastHost = document.createElement('div');
    toastHost.id = 'iwqmToastHost';
    toastHost.className = 'iwqm-toast-host';
    toastHost.setAttribute('aria-live', 'polite');
    document.body.appendChild(toastHost);
  }

  let modalHost = document.getElementById('iwqmModalHost');
  if(!modalHost){
    modalHost = document.createElement('div');
    modalHost.id = 'iwqmModalHost';
    modalHost.className = 'iwqm-modal-host';
    document.body.appendChild(modalHost);
  }

  return {toastHost, modalHost};
}

function showMessage(message, type = 'success'){
  const {toastHost} = ensureUiPopupLayer();
  const normalized = ['success','error','warning','info'].includes(type) ? type : 'info';
  const toast = document.createElement('section');
  toast.className = `iwqm-toast ${normalized}`;
  toast.setAttribute('role', normalized === 'error' ? 'alert' : 'status');
  toast.innerHTML = `
    <span class="iwqm-toast-icon">${normalized === 'success' ? '✓' : normalized === 'error' ? '!' : normalized === 'warning' ? '!' : 'i'}</span>
    <div class="iwqm-toast-copy">
      <strong>${normalized === 'success' ? 'Success' : normalized === 'error' ? 'Error' : normalized === 'warning' ? 'Warning' : 'Notice'}</strong>
      <p>${esc(message || 'Action completed.')}</p>
    </div>
    <button type="button" class="iwqm-toast-close" aria-label="Close notification">×</button>
  `;

  toastHost.appendChild(toast);
  requestAnimationFrame(() => toast.classList.add('show'));

  const removeToast = () => {
    toast.classList.remove('show');
    setTimeout(() => toast.remove(), 220);
  };

  toast.querySelector('.iwqm-toast-close').addEventListener('click', removeToast);
  setTimeout(removeToast, normalized === 'error' ? 5200 : 3600);
}

function showConfirm(options = {}){
  const {modalHost} = ensureUiPopupLayer();
  const title = options.title || 'Please confirm';
  const message = options.message || 'Are you sure you want to continue?';
  const confirmText = options.confirmText || 'Confirm';
  const cancelText = options.cancelText || 'Cancel';
  const danger = Boolean(options.danger);

  return new Promise(resolve => {
    modalHost.innerHTML = `
      <div class="iwqm-modal-backdrop" role="presentation"></div>
      <section class="iwqm-modal-card ${danger ? 'danger' : ''}" role="dialog" aria-modal="true" aria-labelledby="iwqmConfirmTitle">
        <div class="iwqm-modal-icon">${danger ? '!' : '?'}</div>
        <div class="iwqm-modal-copy">
          <h3 id="iwqmConfirmTitle">${esc(title)}</h3>
          <p>${esc(message)}</p>
        </div>
        <div class="iwqm-modal-actions">
          <button type="button" class="btn btn-muted iwqm-modal-cancel">${esc(cancelText)}</button>
          <button type="button" class="btn ${danger ? 'btn-danger' : 'btn-primary'} iwqm-modal-confirm">${esc(confirmText)}</button>
        </div>
      </section>
    `;
    modalHost.classList.add('active');

    const close = value => {
      modalHost.classList.remove('active');
      setTimeout(() => { modalHost.innerHTML = ''; }, 180);
      resolve(value);
    };

    modalHost.querySelector('.iwqm-modal-cancel').focus();
    modalHost.querySelector('.iwqm-modal-cancel').addEventListener('click', () => close(false));
    modalHost.querySelector('.iwqm-modal-confirm').addEventListener('click', () => close(true));
    modalHost.querySelector('.iwqm-modal-backdrop').addEventListener('click', () => close(false));

    const onKey = event => {
      if(event.key === 'Escape'){
        document.removeEventListener('keydown', onKey);
        close(false);
      }
      if(event.key === 'Enter'){
        document.removeEventListener('keydown', onKey);
        close(true);
      }
    };
    document.addEventListener('keydown', onKey, {once:false});
  });
}

async function loadDashboard(){
  if(!document.getElementById('map') || dashboardLoading) return;
  dashboardLoading = true;

  try{
    // Station metadata, login, users and map configuration remain on ByetHost.
    if(isByetHostMode() && window.IWQM_BOOTSTRAP_DASHBOARD && !stationData.length){
      stationData = Array.isArray(window.IWQM_BOOTSTRAP_DASHBOARD.stations)
        ? window.IWQM_BOOTSTRAP_DASHBOARD.stations
        : [];
    }

    // Sensor readings are fetched from the external machine-to-machine API.
    if(hasExternalSensorApi()){
      try{
        const data = await getJSON(withCacheBuster(sensorApiUrl('latest')));
        data.stations = stationData;
        applyDashboardData(data);
        return;
      }catch(error){
        // Keep the dashboard usable even when the external Worker is temporarily
        // unavailable. Station metadata and any server-rendered fallback data
        // can still be displayed instead of leaving the page stuck on Loading.
        if(window.IWQM_BOOTSTRAP_DASHBOARD){
          applyDashboardData(window.IWQM_BOOTSTRAP_DASHBOARD);
        }
        showMessage('Cloudflare sensor API is temporarily unavailable. Showing the available dashboard data. ' + error.message, 'warning');
        return;
      }
    }

    if(isByetHostMode()){
      if(window.IWQM_BOOTSTRAP_DASHBOARD){
        applyDashboardData(window.IWQM_BOOTSTRAP_DASHBOARD);
      }
      showMessage('External sensor API is not configured yet. Set SENSOR_API_BASE_URL in includes/config.php after deploying the Cloudflare Worker.', 'warning');
      return;
    }

    const data = await getJSON(withCacheBuster(apiUrl('latest.php')));
    applyDashboardData(data);
  }finally{
    dashboardLoading = false;
  }
}

function applyDashboardData(data){
  if(!data || data.ok === false){
    const message = data?.message || 'Dashboard data could not be loaded.';
    const stationBox = document.getElementById('stationList');
    const latestTable = document.getElementById('latestTable');
    if(stationBox) stationBox.innerHTML = `<p>${esc(message)}</p>`;
    if(latestTable) latestTable.innerHTML = `<tr><td colspan="6">${esc(message)}</td></tr>`;
    return;
  }

  latestData = Array.isArray(data.latest) ? data.latest : [];
  if(Array.isArray(data.stations) && data.stations.length){
    stationData = data.stations;
  }
  const summary = data.summary || {};
  const transmissions = Array.isArray(data.recent_transmissions) ? data.recent_transmissions : (data.latest_transmission ? [data.latest_transmission] : []);

  if(!dashboardNotificationsReady){
    lastSeenTransmissionLogId = Number(transmissions[transmissions.length - 1]?.log_id || 0) || null;
    dashboardNotificationsReady = true;
  }else{
    handleTransmissionNotifications(transmissions);
  }

  renderStationList();
  renderLatestTable();
  renderMap();

  if(!selectedStationId && latestData[0]) selectedStationId = Number(latestData[0].station_id);
  if(!selectedStationId){
    const displayStations = getMapStationsForDisplay();
    if(displayStations[0]) selectedStationId = Number(displayStations[0].station_id);
  }
  renderSelectedPanel(selectedStationId);
  updateReadingKpis(selectedStationId);
}

function requestDashboardBridgeRefresh(){
  if(!isByetHostMode()) return;
  const frame = document.getElementById('iwqmDashboardBridge');
  if(!frame) return;
  const base = apiUrl('browser_bridge.php');
  frame.src = withCacheBuster(base);
}

window.addEventListener('message', event => {
  if(!isByetHostMode()) return;
  if(event.origin !== window.location.origin) return;
  if(!event.data || event.data.type !== 'IWQM_DASHBOARD_BRIDGE') return;
  const payload = event.data.payload;
  if(payload && payload.ok !== false){
    window.IWQM_BOOTSTRAP_DASHBOARD = payload;
    applyDashboardData(payload);
  }
});

function latestByStation(stationId){
  return latestData.find(row => Number(row.station_id) === Number(stationId));
}

function renderStationList(){
  const box = document.getElementById('stationList');
  if(!box) return;
  if(!stationData.length){ box.innerHTML = '<p>No stations found.</p>'; return; }

  box.innerHTML = stationData.map(station => {
    const latest = latestByStation(station.station_id);
    return `<article class="station-card ${Number(selectedStationId) === Number(station.station_id) ? 'active' : ''}" data-station-id="${station.station_id}">
      <h4>${esc(station.station_name)}</h4>
      <p>${esc(station.area_name)} • ${esc(station.zone_name || '')}</p>
      <div style="margin-top:8px">${latest ? parameterBadgeRow(latest) : '<span class="badge">No Data</span>'}</div>
      <div class="readings-mini">
        <span>pH: ${peso(latest?.ph_value)}</span>
        <span>Temp: ${peso(latest?.temperature_value)} °C</span>
        <span>Turb: ${peso(latest?.turbidity_value)} NTU</span>
        <span>TDS: ${peso(latest?.tds_value)} ppm</span>
      </div>
    </article>`;
  }).join('');

  box.querySelectorAll('.station-card').forEach(card => {
    card.addEventListener('click', () => {
      selectedStationId = Number(card.dataset.stationId);
      renderStationList();
      renderSelectedPanel(selectedStationId);
      updateReadingKpis(selectedStationId);
      const latest = latestByStation(selectedStationId);
      const station = stationData.find(s => Number(s.station_id) === selectedStationId);
      if(map && station){ map.setView(getStationMapCoords(station), 16); }
      markers.forEach(m => {
        if(Number(m.stationId) === selectedStationId){ m.openPopup(); }
      });
    });
  });
}

function renderLatestTable(){
  const tbody = document.getElementById('latestTable');
  if(!tbody) return;
  if(!latestData.length){ tbody.innerHTML = '<tr><td colspan="6">No latest readings yet.</td></tr>'; return; }

  tbody.innerHTML = latestData.map(row => `<tr>
    <td>${esc(row.station_name)}</td>
    <td>${metricStatus(row.ph_value, row.ph_status)}</td>
    <td>${metricStatus(row.temperature_value, row.temperature_status, '°C')}</td>
    <td>${metricStatus(row.turbidity_value, row.turbidity_status, 'NTU')}</td>
    <td>${metricStatus(row.tds_value, row.tds_status, 'ppm')}</td>
    <td>${fmt(row.received_at)}</td>
  </tr>`).join('');
}

function renderSelectedPanel(stationId){
  const panel = document.getElementById('selectedPanel');
  if(!panel) return;
  const station = getMapStationsForDisplay().find(s => Number(s.station_id) === Number(stationId));
  const row = latestByStation(stationId);
  if(!station){ panel.innerHTML = '<h3>Selected Station</h3><p>Select a station from the map or list.</p>'; return; }

  panel.innerHTML = `<h3>${esc(station.station_name)}</h3>
    <p>${esc(station.station_code)} • ${esc(station.area_name)} • ${esc(station.zone_name || '')}</p>
    <p style="margin-top:8px">Map point: ${getStationMapCoords(station).map(v => Number(v).toFixed(6)).join(', ')}</p>
    <p>Node: ${esc(station.node_status || 'Active')} • Signal: ${esc(station.signal_status || '--')}</p>
    <hr style="border:0;border-top:1px solid var(--line);margin:14px 0">
    ${row ? `<div class="readings-mini selected-readings-grid">
      <span><small>pH</small><strong>${row.ph_value}</strong><em>${row.ph_status}</em></span>
      <span><small>Temperature</small><strong>${row.temperature_value} °C</strong><em>${row.temperature_status}</em></span>
      <span><small>Turbidity</small><strong>${row.turbidity_value} NTU</strong><em>${row.turbidity_status}</em></span>
      <span><small>TDS</small><strong>${row.tds_value} ppm</strong><em>${row.tds_status}</em></span>
    </div>
    <div style="margin-top:14px">${parameterBadgeRow(row)}</div>
    <p style="margin-top:10px">Received: ${fmt(row.received_at)}</p>` : `<p style="margin-top:10px">No sensor reading received yet. This pin is shown as the default station point on the canal map.</p>`}`;
}


function createTileLayer(styleKey){
  const style = MAP_STYLES[styleKey] || MAP_STYLES.satellite;
  return L.tileLayer(style.url, style.options);
}

function drawIrrigationMapLayer(targetMap){
  const group = L.layerGroup();

  L.polyline(IRRIGATION_ROUTE, {
    pane: 'canalPane',
    color: '#006b2f',
    weight: 13,
    opacity: 0.44,
    lineCap: 'round',
    lineJoin: 'round',
    className: 'canal-line-shadow'
  }).addTo(group);

  L.polyline(IRRIGATION_ROUTE, {
    pane: 'canalPane',
    color: '#00a650',
    weight: 7,
    opacity: 0.98,
    lineCap: 'round',
    lineJoin: 'round',
    className: 'canal-line-main'
  })
  .bindPopup(`
    <div class="route-popup-box">
      <div class="route-popup-title">${CONVEYANCE_CANAL_LABEL}</div>
      <div class="route-popup-meta">Length of the conveyance canal: <strong>${CONVEYANCE_CANAL_LENGTH}</strong></div>
    </div>
  `)
  .addTo(group);

  L.marker(IRRIGATION_LABEL_POINTS.tdd, {
    pane: 'stationPane',
    icon: L.divIcon({
      className: 'local-map-label-icon',
      html: '<div class="tdd-map-point"><span class="tdd-map-logo">≋</span><strong>TDD</strong></div>',
      iconSize: [74, 34],
      iconAnchor: [8, 18]
    }),
    interactive: false,
    zIndexOffset: 1000
  }).addTo(group);

  group.addTo(targetMap);
  return group;
}

function syncMapStyleChips(){
  document.querySelectorAll('.map-style-chip').forEach(button => {
    const active = button.dataset.mapStyle === currentMapStyle;
    button.classList.toggle('active', active);
    button.setAttribute('aria-pressed', String(active));
  });
}

function applyMapStyle(styleKey){
  currentMapStyle = MAP_STYLES[styleKey] ? styleKey : 'satellite';
  localStorage.setItem('iwqmMapStyle', currentMapStyle);
  syncMapStyleChips();

  if(!map) return;

  if(baseLayer){
    map.removeLayer(baseLayer);
  }

  baseLayer = createTileLayer(currentMapStyle).addTo(map);

  if(irrigationLayer){
    irrigationLayer.bringToFront();
  }

  markers.forEach(marker => {
    if(marker.bringToFront) marker.bringToFront();
  });

  setTimeout(() => map.invalidateSize(), 120);
}

function bindMapStyleOptions(){
  document.querySelectorAll('.map-style-chip').forEach(button => {
    button.addEventListener('click', event => {
      event.preventDefault();
      applyMapStyle(button.dataset.mapStyle);
    });
  });
  syncMapStyleChips();
}

function ensureMapPanes(){
  if(!map) return;
  if(!map.getPane('canalPane')){
    map.createPane('canalPane');
    map.getPane('canalPane').style.zIndex = 430;
    map.getPane('canalPane').style.pointerEvents = 'auto';
  }
  if(!map.getPane('stationPane')){
    map.createPane('stationPane');
    map.getPane('stationPane').style.zIndex = 900;
    map.getPane('stationPane').style.pointerEvents = 'auto';
  }
}

function buildStationMarkerPopup(station, latest, status){
  const popupBody = latest ? `
    <div class="station-popup-status-row station-popup-status-parameter-row">
      ${parameterBadgeRow(latest)}
    </div>
    <section class="station-popup-metrics" aria-label="Latest water quality readings">
      <div class="station-popup-metric"><span>pH</span><strong>${latest.ph_value}</strong><em class="${String(latest.ph_status || '').toLowerCase()}">${esc(latest.ph_status || '')}</em></div>
      <div class="station-popup-metric"><span>Temperature</span><strong>${latest.temperature_value} °C</strong><em class="${String(latest.temperature_status || '').toLowerCase()}">${esc(latest.temperature_status || '')}</em></div>
      <div class="station-popup-metric"><span>Turbidity</span><strong>${latest.turbidity_value} NTU</strong><em class="${String(latest.turbidity_status || '').toLowerCase()}">${esc(latest.turbidity_status || '')}</em></div>
      <div class="station-popup-metric"><span>TDS</span><strong>${latest.tds_value} ppm</strong><em class="${String(latest.tds_status || '').toLowerCase()}">${esc(latest.tds_status || '')}</em></div>
    </section>
    <div class="station-popup-received">Received: ${fmt(latest.received_at)}</div>
  ` : `
    <div class="station-popup-empty">Default map pin. No latest sensor reading received yet.</div>
  `;

  return `
    <article class="station-popup-card">
      <header class="station-popup-header">
        <span class="station-popup-code">${esc(station.station_code || 'STN')}</span>
        <h4>${esc(station.station_name)} - ${esc(station.zone_name || 'Tarlac North Main Canal')}</h4>
        <p>${esc(station.area_name || '')}</p>
      </header>
      <div class="station-popup-status-row">
        <span class="station-popup-signal">Signal: ${esc(station.signal_status || 'Stable')}</span>
      </div>
      ${popupBody}
    </article>
  `;
}

function renderMap(){
  if(typeof window.L === 'undefined'){
    const mapBox = document.getElementById('map');
    if(mapBox){
      mapBox.innerHTML = '<div class="map-load-fallback"><strong>Map library did not load.</strong><span>The dashboard data is still available. Refresh the page when the internet connection is stable.</span></div>';
    }
    return;
  }

  const mapWasReady = Boolean(map);

  if(!map){
    currentMapStyle = MAP_STYLES[currentMapStyle] ? currentMapStyle : 'satellite';
    map = L.map('map', {
      zoomAnimation: true,
      fadeAnimation: true,
      markerZoomAnimation: true,
      preferCanvas: false
    }).setView(IRRIGATION_MAP_CENTER, 15);

    ensureMapPanes();
    baseLayer = createTileLayer(currentMapStyle).addTo(map);
    irrigationLayer = drawIrrigationMapLayer(map);
    map.fitBounds(IRRIGATION_FOCUS_BOUNDS, { padding: [18, 18], animate: false });

    map.on('popupopen', () => {
      const mapEl = document.getElementById('map');
      if(mapEl) mapEl.classList.add('map-popup-open');
    });

    map.on('popupclose', () => {
      const mapEl = document.getElementById('map');
      if(mapEl) mapEl.classList.remove('map-popup-open');
      markers.forEach(m => { if(m && m._icon) m._icon.classList.remove('station-popup-open'); });
    });

    syncMapStyleChips();
  }else{
    ensureMapPanes();
  }

  const displayStations = getMapStationsForDisplay();
  const activeMarkerIds = new Set();

  displayStations.forEach(station => {
    const latest = latestByStation(station.station_id);
    const status = getStationStatusForMarker(station);
    const markerCoords = getStationMapCoords(station);

    if(!Number.isFinite(Number(markerCoords[0])) || !Number.isFinite(Number(markerCoords[1]))) return;

    const stationKey = String(station.station_id);
    activeMarkerIds.add(stationKey);

    const icon = makeAlwaysVisibleIcon(status, station.station_name);
    const zIndexOffset = String(status).toLowerCase() === 'critical' ? 20000 : 16000;
    let marker = markerByStationId[stationKey];
    const wasOpen = marker && marker.isPopupOpen && marker.isPopupOpen();

    if(!marker){
      marker = L.marker(markerCoords, {
        icon,
        pane: 'stationPane',
        keyboard: false,
        riseOnHover: true,
        zIndexOffset
      }).addTo(map);

      marker.stationId = station.station_id;
      marker.on('add', () => {
        if(marker._icon){
          marker._icon.style.zIndex = String(String(status).toLowerCase() === 'critical' ? 1000000 : 999999);
          marker._icon.style.display = 'block';
          marker._icon.style.visibility = 'visible';
          marker._icon.style.opacity = '1';
        }
      });
      marker.on('popupopen', () => { if(marker._icon) marker._icon.classList.add('station-popup-open'); });
      marker.on('popupclose', () => { if(marker._icon) marker._icon.classList.remove('station-popup-open'); });
      marker.on('click', () => {
        selectedStationId = Number(marker.stationId);
        renderStationList();
        renderSelectedPanel(selectedStationId);
        updateReadingKpis(selectedStationId);
      });
      markerByStationId[stationKey] = marker;
    }else{
      marker.setLatLng(markerCoords);
      marker.setIcon(icon);
      marker.options.zIndexOffset = zIndexOffset;
      marker.stationId = station.station_id;
    }

    if(marker._icon){
      marker._icon.style.zIndex = String(String(status).toLowerCase() === 'critical' ? 1000000 : 999999);
      marker._icon.style.display = 'block';
      marker._icon.style.visibility = 'visible';
      marker._icon.style.opacity = '1';
    }

    marker.unbindPopup();
    marker.bindPopup(buildStationMarkerPopup(station, latest, status), {
      autoPan: true,
      offset: L.point(24, -10),
      maxWidth: 380,
      minWidth: 300,
      className: 'station-reading-popup clean-station-popup'
    });

    if(wasOpen){
      marker.openPopup();
    }
  });

  Object.keys(markerByStationId).forEach(stationKey => {
    if(!activeMarkerIds.has(stationKey)){
      markerByStationId[stationKey].remove();
      delete markerByStationId[stationKey];
    }
  });

  markers = Object.values(markerByStationId);

  if(irrigationLayer){
    irrigationLayer.eachLayer(layer => {
      if(layer.bringToFront) layer.bringToFront();
    });
  }

  markers.forEach(marker => {
    if(marker.bringToFront) marker.bringToFront();
  });

  // Only fit/resize on first map creation. Auto-refresh updates data and markers
  // without resetting zoom, dragging position, tiles, or the map viewport.
  if(!mapWasReady){
    const validCoords = displayStations
      .map(s => getStationMapCoords(s))
      .filter(coords => Number.isFinite(Number(coords[0])) && Number.isFinite(Number(coords[1])));

    if(validCoords.length){
      const bounds = L.latLngBounds([...IRRIGATION_ROUTE, ...validCoords]);
      map.fitBounds(bounds.pad(0.08), { padding: [18, 18], animate: false });
    }else{
      map.fitBounds(IRRIGATION_FOCUS_BOUNDS, { padding: [18, 18], animate: false });
    }

    setTimeout(() => {
      if(map){
        map.invalidateSize();
        markers.forEach(marker => marker.bringToFront && marker.bringToFront());
      }
    }, 80);
  }
}


async function loadHistory(){
  if(!document.getElementById('historyTable') || historyLoading) return;
  historyLoading = true;
  try{
    const form = document.getElementById('historyFilter');
    const params = new URLSearchParams(new FormData(form));
    const url = hasExternalSensorApi()
      ? `${sensorApiUrl('history')}?${params.toString()}`
      : `${apiUrl('history.php')}?${params.toString()}`;
    const data = await getJSON(withCacheBuster(url));

    const tbody = document.getElementById('historyTable');
    tbody.innerHTML = data.records.length ? data.records.map(row => `<tr>
      <td>${fmt(row.received_at)}</td>
      <td>${esc(row.station_name)}</td>
      <td>${metricStatus(row.ph_value, row.ph_status)}</td>
      <td>${metricStatus(row.temperature_value, row.temperature_status, '°C')}</td>
      <td>${metricStatus(row.turbidity_value, row.turbidity_status, 'NTU')}</td>
      <td>${metricStatus(row.tds_value, row.tds_status, 'ppm')}</td>
    </tr>`).join('') : '<tr><td colspan="6">No records found.</td></tr>';
  }finally{
    historyLoading = false;
  }
}

async function loadStationsAdmin(){
  if(!document.getElementById('stationsTable')) return;
  const data = await getJSON(apiUrl('stations.php'));
  const tbody = document.getElementById('stationsTable');
  tbody.innerHTML = data.stations.map(st => `<tr>
    <td>${esc(st.station_code)}</td>
    <td>${esc(st.station_name)}</td>
    <td>${esc(st.area_name)}</td>
    <td>${esc(st.zone_name || '')}</td>
    <td>${st.latitude}, ${st.longitude}</td>
    <td>${esc(st.node_status)}</td>
    <td>${esc(st.signal_status || '')}</td>
    <td><button class="btn btn-muted edit-station" data-row='${esc(JSON.stringify(st))}'>Edit</button> <button class="btn btn-danger delete-station" data-id="${st.station_id}">Delete</button></td>
  </tr>`).join('');
}

async function saveStation(event){
  event.preventDefault();
  const payload = Object.fromEntries(new FormData(event.target).entries());
  const data = await getJSON(apiUrl('stations.php'), {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify(payload)});
  showMessage(data.message, 'success');
  event.target.reset();
  document.getElementById('station_id').value = '';
  loadStationsAdmin();
}

async function loadUsersAdmin(){
  if(!document.getElementById('usersTable')) return;
  const data = await getJSON(apiUrl('users.php'));
  const tbody = document.getElementById('usersTable');
  if(!Array.isArray(data.users) || !data.users.length){
    tbody.innerHTML = '<tr><td colspan="8">No user accounts found. Create a new account using the form above.</td></tr>';
    return;
  }
  tbody.innerHTML = data.users.map(user => `<tr>
    <td>${esc(user.full_name)}</td>
    <td>${esc(user.username)}</td>
    <td>${esc(user.email || '')}</td>
    <td>${esc(user.department || '')}</td>
    <td>${esc(user.role)}</td>
    <td>${Number(user.is_active) ? 'Active' : 'Inactive'}</td>
    <td>${fmt(user.last_login)}</td>
    <td><button class="btn btn-muted edit-user" data-row='${esc(JSON.stringify(user))}'>Edit</button> <button class="btn btn-danger delete-user" data-id="${user.id}" data-role="${user.role}">Delete</button></td>
  </tr>`).join('');
}

async function saveUser(event){
  event.preventDefault();
  const payload = Object.fromEntries(new FormData(event.target).entries());
  const data = await getJSON(apiUrl('users.php'), {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify(payload)});
  showMessage(data.message, 'success');
  event.target.reset();
  document.getElementById('user_id').value = '';
  loadUsersAdmin();
}


function applySystemTheme(theme){
  const normalized = theme === 'dark' ? 'dark' : 'light';
  document.documentElement.setAttribute('data-theme', normalized);
  document.body.setAttribute('data-theme', normalized);
  localStorage.setItem('iwqmSystemTheme', normalized);

  document.querySelectorAll('[data-theme-toggle], #systemThemeToggle').forEach(btn => {
    btn.textContent = normalized === 'dark' ? '☀ Light Mode' : '🌙 Dark Mode';
    btn.setAttribute('aria-pressed', String(normalized === 'dark'));
  });
}

function bindSystemThemeToggle(){
  const savedTheme = localStorage.getItem('iwqmSystemTheme') || document.documentElement.getAttribute('data-theme') || 'light';
  applySystemTheme(savedTheme);
}

function startDashboardAutoRefresh(){
  if(!document.getElementById('map')) return;
  if(dashboardRefreshTimer) clearInterval(dashboardRefreshTimer);
  dashboardRefreshTimer = setInterval(() => {
    loadDashboard().catch(err => console.warn(err.message));
  }, DATA_REFRESH_INTERVAL_MS);
}

function startHistoryAutoRefresh(){
  if(!document.getElementById('historyTable')) return;
  if(historyRefreshTimer) clearInterval(historyRefreshTimer);
  historyRefreshTimer = setInterval(() => {
    loadHistory().catch(err => console.warn(err.message));
  }, DATA_REFRESH_INTERVAL_MS);
}

document.addEventListener('visibilitychange', () => {
  if(document.hidden) return;
  loadDashboard().catch(err => console.warn(err.message));
  loadHistory().catch(err => console.warn(err.message));
});

document.addEventListener('DOMContentLoaded', () => {
  bindSystemThemeToggle();

  const refresh = document.getElementById('refreshDashboard');
  if(refresh) refresh.addEventListener('click', () => {
    loadDashboard().then(() => showMessage('Dashboard data refreshed. Map view was preserved.', 'info')).catch(err => showMessage(err.message, 'error'));
  });

  bindMapStyleOptions();

  const historyFilter = document.getElementById('historyFilter');
  if(historyFilter){
    let historyFilterTimer = null;
    const applyHistoryFilter = () => {
      clearTimeout(historyFilterTimer);
      historyFilterTimer = setTimeout(() => {
        if(hasExternalSensorApi()){
          loadHistory().catch(err => showMessage(err.message, 'error'));
        }else if(isByetHostMode()){
          historyFilter.submit();
        }else{
          loadHistory().catch(err => showMessage(err.message, 'error'));
        }
      }, 250);
    };

    historyFilter.addEventListener('submit', event => {
      event.preventDefault();
      applyHistoryFilter();
    });

    historyFilter.querySelectorAll('select, input').forEach(field => {
      field.addEventListener('change', applyHistoryFilter);
      field.addEventListener('input', applyHistoryFilter);
    });
  }

  const stationForm = document.getElementById('stationForm');
  if(stationForm && !isByetHostMode()) stationForm.addEventListener('submit', event => saveStation(event).catch(err => showMessage(err.message, 'error')));

  const userForm = document.getElementById('userForm');
  if(userForm && !isByetHostMode()) userForm.addEventListener('submit', event => saveUser(event).catch(err => showMessage(err.message, 'error')));

  const clearStation = document.getElementById('clearStationForm');
  if(clearStation) clearStation.addEventListener('click', () => { stationForm.reset(); document.getElementById('station_id').value=''; });

  const clearUser = document.getElementById('clearUserForm');
  if(clearUser) clearUser.addEventListener('click', () => { userForm.reset(); document.getElementById('user_id').value=''; });

  document.addEventListener('click', async event => {
    const editStation = event.target.closest('.edit-station');
    if(editStation){
      const st = JSON.parse(editStation.dataset.row);
      ['station_id','station_code','station_name','area_name','zone_name','latitude','longitude','node_status','signal_status','description'].forEach(id => {
        const el = document.getElementById(id);
        if(el) el.value = st[id] ?? '';
      });
      window.scrollTo({top:0, behavior:'smooth'});
    }

    const deleteStation = event.target.closest('.delete-station');
    if(deleteStation){
      const confirmed = await showConfirm({
        title: 'Delete station?',
        message: 'This will delete the station and its related readings. This action cannot be undone.',
        confirmText: 'Delete Station',
        cancelText: 'Cancel',
        danger: true
      });
      if(!confirmed) return;

      const data = await getJSON(apiUrl('stations.php'), {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({action:'delete', station_id:deleteStation.dataset.id})});
      showMessage(data.message, 'success');
      loadStationsAdmin();
    }

    const editUser = event.target.closest('.edit-user');
    if(editUser){
      const user = JSON.parse(editUser.dataset.row);
      document.getElementById('user_id').value = user.id;
      document.getElementById('full_name').value = user.full_name || '';
      document.getElementById('username').value = user.username || '';
      document.getElementById('email').value = user.email || '';
      document.getElementById('department').value = user.department || '';
      document.getElementById('role').value = user.role;
      document.getElementById('is_active').value = user.is_active;
      document.getElementById('password').value = '';
      window.scrollTo({top:0, behavior:'smooth'});
    }

    const deleteUser = event.target.closest('.delete-user');
    if(deleteUser){
      const confirmed = await showConfirm({
        title: 'Delete user account?',
        message: 'This will delete the selected user account. This action cannot be undone.',
        confirmText: 'Delete User',
        cancelText: 'Cancel',
        danger: true
      });
      if(!confirmed) return;

      const data = await getJSON(apiUrl('users.php'), {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({action:'delete', user_id:deleteUser.dataset.id, role:deleteUser.dataset.role})});
      showMessage(data.message, 'success');
      loadUsersAdmin();
    }
  });

  if(document.getElementById('map')){
    loadDashboard().catch(err => showMessage('Dashboard sensor API error: ' + err.message, 'error'));
  }

  if(document.getElementById('historyTable') && hasExternalSensorApi()){
    loadHistory().catch(err => showMessage('History sensor API error: ' + err.message, 'error'));
  }

  if(!isByetHostMode()){
    loadStationsAdmin().catch(err => console.warn(err.message));
    loadUsersAdmin().catch(err => { const tbody = document.getElementById('usersTable'); if(tbody){ tbody.innerHTML = `<tr><td colspan="8">Unable to load user accounts: ${esc(err.message)}</td></tr>`; } showMessage('User Accounts error: ' + err.message, 'error'); });
  }

  startDashboardAutoRefresh();
  if(hasExternalSensorApi() || !isByetHostMode()) startHistoryAutoRefresh();
});
