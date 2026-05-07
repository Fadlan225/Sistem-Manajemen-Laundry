<script setup>
/**
 * RouteMap.vue
 * Shows courier route to customer using OSRM + Leaflet polyline.
 * Props:
 *   courierLat/Lng  – courier's current GPS position
 *   customerLat/Lng – customer's saved address coordinates
 *   orderId         – used to poll /courier/location/{order_id}
 *   isCourier       – if true, also sends courier's own location
 *   deliveryId      – required if isCourier=true (for POST /courier/location/update)
 *   height          – map height CSS string
 */
import { ref, onMounted, onUnmounted, watch } from 'vue';
import 'leaflet/dist/leaflet.css';

const props = defineProps({
    courierLat:  { type: Number, default: null },
    courierLng:  { type: Number, default: null },
    customerLat: { type: Number, required: true },
    customerLng: { type: Number, required: true },
    orderId:     { type: Number, required: true },
    isCourier:   { type: Boolean, default: false },
    deliveryId:  { type: Number, default: null },
    height:      { type: String, default: '400px' },
    label:       { type: String, default: 'Pelanggan' },
});

const mapEl       = ref(null);
const isLoading   = ref(true);
const statusMsg   = ref('Memuat peta...');
const hasRoute    = ref(false);

let map           = null;
let courierMarker = null;
let customerMarker= null;
let routePolyline = null;
let pollInterval  = null;
let geoWatchId    = null;

const TILE_URL  = import.meta.env.VITE_MAP_TILE_URL  || 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
const OSRM_URL  = import.meta.env.VITE_OSRM_URL      || 'https://router.project-osrm.org';
const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

// ── Marker icon factories ─────────────────────────────────────────────────────
function makeCourierIcon(L) {
    return L.divIcon({
        html: `<div style="background:#3B82F6;width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;border:3px solid white;box-shadow:0 2px 10px rgba(59,130,246,0.5)">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="white"><path d="M12 2a5 5 0 1 0 0 10A5 5 0 0 0 12 2zm0 12c-5.33 0-8 2.67-8 4v2h16v-2c0-1.33-2.67-4-8-4z"/></svg>
        </div>`,
        iconSize:   [36, 36],
        iconAnchor: [18, 18],
        className:  '',
    });
}
function makeCustomerIcon(L) {
    return L.divIcon({
        html: `<div style="background:#E30613;width:28px;height:28px;border-radius:50% 50% 50% 0;transform:rotate(-45deg);border:3px solid white;box-shadow:0 2px 8px rgba(227,6,19,0.4)"></div>`,
        iconSize:   [28, 28],
        iconAnchor: [14, 28],
        className:  '',
    });
}

// ── Route drawing ─────────────────────────────────────────────────────────────
async function drawRoute(L, fromLat, fromLng, toLat, toLng) {
    const url = `${OSRM_URL}/route/v1/driving/${fromLng},${fromLat};${toLng},${toLat}?overview=full&geometries=geojson`;
    try {
        const res  = await fetch(url);
        const data = await res.json();
        const coords = data?.routes?.[0]?.geometry?.coordinates;
        if (!coords) return;

        const latlngs = coords.map(([lng, lat]) => [lat, lng]);

        if (routePolyline) {
            routePolyline.setLatLngs(latlngs);
        } else {
            routePolyline = L.polyline(latlngs, {
                color:     '#3B82F6',
                weight:    5,
                opacity:   0.85,
                dashArray: null,
            }).addTo(map);
        }
        hasRoute.value = true;
        statusMsg.value = '';

        // Fit map to show both markers + route
        const group = L.featureGroup([courierMarker, customerMarker, routePolyline]);
        map.fitBounds(group.getBounds().pad(0.15));
    } catch (e) {
        statusMsg.value = 'Gagal memuat rute.';
    }
}

// ── Courier marker update ─────────────────────────────────────────────────────
let _L = null; // cached Leaflet ref

function updateCourierPosition(lat, lng) {
    if (!_L || !map) return;
    if (courierMarker) {
        courierMarker.setLatLng([lat, lng]);
    } else {
        courierMarker = _L.marker([lat, lng], { icon: makeCourierIcon(_L) })
            .addTo(map)
            .bindPopup('<b style="font-size:11px;">Kurir</b>');
    }
    drawRoute(_L, lat, lng, props.customerLat, props.customerLng);
}

// ── POST courier own location ─────────────────────────────────────────────────
async function postCourierLocation(lat, lng) {
    if (!props.deliveryId) return;
    try {
        await fetch(route('courier.location.update'), {
            method:  'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF_TOKEN,
            },
            body: JSON.stringify({
                latitude:    lat,
                longitude:   lng,
                delivery_id: props.deliveryId,
            }),
        });
    } catch (e) { /* silent */ }
}

// ── Poll server for courier location ─────────────────────────────────────────
async function pollCourierLocation() {
    try {
        const res  = await fetch(route('courier.location.get', props.orderId));
        const data = await res.json();
        if (data?.latitude && data?.longitude) {
            updateCourierPosition(data.latitude, data.longitude);
        }
    } catch (e) { /* silent */ }
}

// ── Lifecycle ─────────────────────────────────────────────────────────────────
onMounted(async () => {
    const L = await import('leaflet');
    _L = L;

    const midLat = (props.customerLat + (props.courierLat || props.customerLat)) / 2;
    const midLng = (props.customerLng + (props.courierLng || props.customerLng)) / 2;

    map = L.map(mapEl.value, { zoomControl: true }).setView([midLat, midLng], 13);

    L.tileLayer(TILE_URL, {
        attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        maxZoom: 19,
    }).addTo(map);

    customerMarker = L.marker([props.customerLat, props.customerLng], { icon: makeCustomerIcon(L) })
        .addTo(map)
        .bindPopup(`<b style="font-size:11px;">${props.label}</b>`);

    // CRITICAL: Fix for grey/broken map loading issue
    setTimeout(() => {
        isLoading.value = false;
        setTimeout(() => {
            if (map) map.invalidateSize();
        }, 100);
    }, 400);

    // Initial courier position
    if (props.courierLat && props.courierLng) {
        updateCourierPosition(props.courierLat, props.courierLng);
    }

    // ── Courier mode: stream own GPS + update backend ─────────────────────────
    if (props.isCourier && navigator.geolocation) {
        geoWatchId = navigator.geolocation.watchPosition(
            (pos) => {
                const { latitude, longitude } = pos.coords;
                updateCourierPosition(latitude, longitude);
                postCourierLocation(latitude, longitude);
            },
            null,
            { enableHighAccuracy: true, maximumAge: 5000, timeout: 10000 }
        );
    }

    // ── Customer mode: poll server every 8 seconds ────────────────────────────
    if (!props.isCourier) {
        await pollCourierLocation();
        pollInterval = setInterval(pollCourierLocation, 8000);
    }

    statusMsg.value = '';
});

onUnmounted(() => {
    if (pollInterval) clearInterval(pollInterval);
    if (geoWatchId !== null) navigator.geolocation.clearWatch(geoWatchId);
    if (map) { map.remove(); map = null; }
});
</script>

<template>
    <div class="route-map-wrapper">
        <!-- Loading -->
        <div v-if="isLoading" :style="{ height }" class="flex flex-col items-center justify-center bg-gray-100 rounded-2xl gap-2">
            <i class="fas fa-spinner fa-spin text-2xl text-blue-500"></i>
            <p class="text-xs text-gray-500 font-bold">{{ statusMsg }}</p>
        </div>

        <div v-show="!isLoading" class="relative">
            <!-- Map -->
            <div ref="mapEl" :style="{ height }" class="rounded-2xl overflow-hidden border border-gray-200 shadow-md"></div>

            <!-- Legend -->
            <div class="absolute top-3 left-3 z-[400] bg-white/90 backdrop-blur-sm rounded-xl shadow-md px-3 py-2 space-y-1.5 text-[10px] font-bold text-gray-700 border border-gray-100">
                <div class="flex items-center gap-2">
                    <div class="w-3.5 h-3.5 rounded-full bg-blue-500 border-2 border-white shadow-sm shrink-0"></div>
                    <span>Kurir</span>
                </div>
                <div class="flex items-center gap-2">
                    <div class="w-3.5 h-3.5 rounded-full bg-[#E30613] border-2 border-white shadow-sm shrink-0"></div>
                    <span>{{ label }}</span>
                </div>
                <div v-if="hasRoute" class="flex items-center gap-2">
                    <div class="w-4 h-1 bg-blue-500 rounded shrink-0"></div>
                    <span>Rute</span>
                </div>
            </div>

            <!-- Status message (no courier location yet) -->
            <div v-if="statusMsg && !isLoading"
                 class="absolute bottom-3 left-1/2 -translate-x-1/2 z-[400] bg-black/60 text-white text-[10px] font-bold px-3 py-1.5 rounded-full backdrop-blur-sm pointer-events-none whitespace-nowrap">
                <i class="fas fa-satellite-dish mr-1 animate-pulse"></i> {{ statusMsg || 'Menunggu lokasi kurir...' }}
            </div>
        </div>
    </div>
</template>
