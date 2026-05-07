<script setup>
/**
 * RealtimeRouteMap.vue
 *
 * Upgraded RouteMap with:
 * - Laravel Echo WebSocket for instant courier position updates
 * - HTTP polling fallback when Echo is unavailable
 * - Smooth marker interpolation (animation frames)
 * - Custom SVG icons: user, branch, courier
 * - OSRM dynamic route redraw on position change
 *
 * Props:
 *   orderId       – used for Echo channel & polling
 *   deliveryId    – for courier GPS push
 *   courierLat/Lng – initial courier position (server-rendered)
 *   customerLat/Lng – destination
 *   branchLat/Lng  – selected branch (optional)
 *   isCourier     – if true: stream GPS; if false: listen for updates
 *   height        – CSS height string
 */
import { ref, onMounted, onUnmounted, watch } from 'vue';
import 'leaflet/dist/leaflet.css';

const props = defineProps({
    orderId:     { type: [Number, String], required: true },
    deliveryId:  { type: [Number, String], default: null },
    courierLat:  { type: Number, default: null },
    courierLng:  { type: Number, default: null },
    customerLat: { type: Number, default: null },
    customerLng: { type: Number, default: null },
    branchLat:   { type: Number, default: null },
    branchLng:   { type: Number, default: null },
    isCourier:   { type: Boolean, default: false },
    height:      { type: String, default: '360px' },
});

const emit = defineEmits(['distance', 'duration']);

// ── DOM ref ────────────────────────────────────────────────────────────────
const mapEl = ref(null);

// ── Internal state ─────────────────────────────────────────────────────────
let _L              = null;
let map             = null;
let courierMarker   = null;
let customerMarker  = null;
let branchMarker    = null;
let routeLayer      = null;
let watchId         = null;
let pollTimer       = null;
let echoChannel     = null;
let animFrame       = null;

// current displayed courier position
let currentPos = { lat: props.courierLat, lng: props.courierLng };
// target position we're interpolating toward
let targetPos  = { lat: props.courierLat, lng: props.courierLng };

// ── Custom SVG icons ────────────────────────────────────────────────────────
function makeIcon(L, svg, size = [36, 36]) {
    return L.divIcon({
        html: svg,
        className: '',
        iconSize: size,
        iconAnchor: [size[0] / 2, size[1]],
        popupAnchor: [0, -size[1]],
    });
}

const COURIER_SVG = `
<svg width="36" height="36" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg">
  <circle cx="18" cy="18" r="17" fill="#E30613" stroke="white" stroke-width="2"/>
  <text x="18" y="23" text-anchor="middle" font-size="16" fill="white">🛵</text>
</svg>`;

const CUSTOMER_SVG = `
<svg width="32" height="40" viewBox="0 0 32 40" fill="none" xmlns="http://www.w3.org/2000/svg">
  <path d="M16 0C7.163 0 0 7.163 0 16c0 10.5 16 24 16 24S32 26.5 32 16C32 7.163 24.837 0 16 0z" fill="#2563EB"/>
  <circle cx="16" cy="16" r="7" fill="white"/>
  <circle cx="16" cy="16" r="4" fill="#2563EB"/>
</svg>`;

const BRANCH_SVG = `
<svg width="32" height="40" viewBox="0 0 32 40" fill="none" xmlns="http://www.w3.org/2000/svg">
  <path d="M16 0C7.163 0 0 7.163 0 16c0 10.5 16 24 16 24S32 26.5 32 16C32 7.163 24.837 0 16 0z" fill="#F59E0B"/>
  <text x="16" y="22" text-anchor="middle" font-size="14" fill="white">🏪</text>
</svg>`;

// ── OSRM route fetch ────────────────────────────────────────────────────────
const OSRM = import.meta.env.VITE_OSRM_URL ?? 'https://router.project-osrm.org';

async function fetchRoute(fromLat, fromLng, toLat, toLng) {
    if (!fromLat || !fromLng || !toLat || !toLng) return null;
    try {
        const url = `${OSRM}/route/v1/driving/${fromLng},${fromLat};${toLng},${toLat}?overview=full&geometries=geojson`;
        const res  = await fetch(url);
        const data = await res.json();
        if (data.code !== 'Ok' || !data.routes?.length) return null;
        return data.routes[0];
    } catch { return null; }
}

async function drawRoute(fromLat, fromLng) {
    const toLat = props.customerLat;
    const toLng = props.customerLng;
    if (!_L || !map || !toLat || !toLng) return;

    const route = await fetchRoute(fromLat, fromLng, toLat, toLng);
    if (!route) return;

    if (routeLayer) map.removeLayer(routeLayer);

    routeLayer = _L.geoJSON(route.geometry, {
        style: { color: '#E30613', weight: 4, opacity: 0.85, dashArray: '8,4' },
    }).addTo(map);

    const dist = route.distance;
    const dur  = Math.round(route.duration / 60);
    emit('distance', dist);
    emit('duration', dur);
}

// ── Smooth interpolation ────────────────────────────────────────────────────
function lerp(a, b, t) { return a + (b - a) * t; }

function animateCourier() {
    if (!courierMarker || !_L) return;

    const SPEED = 0.07; // 0–1 per frame; higher = faster catch-up
    const dLat  = Math.abs(targetPos.lat - currentPos.lat);
    const dLng  = Math.abs(targetPos.lng - currentPos.lng);

    if (dLat > 0.000001 || dLng > 0.000001) {
        currentPos.lat = lerp(currentPos.lat, targetPos.lat, SPEED);
        currentPos.lng = lerp(currentPos.lng, targetPos.lng, SPEED);
        courierMarker.setLatLng([currentPos.lat, currentPos.lng]);
    }

    animFrame = requestAnimationFrame(animateCourier);
}

// ── Update courier position (called from Echo OR polling) ───────────────────
async function onCourierMoved(lat, lng) {
    if (!_L || !map) return;

    targetPos = { lat, lng };

    if (!courierMarker) {
        courierMarker = _L.marker([lat, lng], {
            icon: makeIcon(_L, COURIER_SVG),
        }).addTo(map).bindPopup('Kurir');
        currentPos = { lat, lng };
        if (!animFrame) animateCourier();
    }

    await drawRoute(lat, lng);
}

// ── CSRF token helper ───────────────────────────────────────────────────────
function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

// ── Courier side: stream GPS via watchPosition ──────────────────────────────
function startGPSStream() {
    if (!navigator.geolocation || !props.deliveryId) return;

    let lastSent = 0;

    watchId = navigator.geolocation.watchPosition(
        async (pos) => {
            const now = Date.now();
            if (now - lastSent < 3000) return; // throttle to 3 s
            lastSent = now;

            const lat = pos.coords.latitude;
            const lng = pos.coords.longitude;

            await fetch('/courier/location/update', {
                method: 'POST',
                headers: {
                    'Content-Type':  'application/json',
                    'Accept':        'application/json',
                    'X-CSRF-TOKEN':  csrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    latitude:    lat,
                    longitude:   lng,
                    delivery_id: props.deliveryId,
                }),
            });

            // Update own marker locally
            onCourierMoved(lat, lng);
        },
        null,
        { enableHighAccuracy: true, maximumAge: 5000 },
    );
}

// ── SIMULATION ──────────────────────────────────────────────────────────────
async function simulateArrival() {
    if (!props.customerLat || !props.customerLng || !props.deliveryId) return;
    
    // Stop the real GPS from overwriting the simulated location!
    if (watchId !== null) {
        navigator.geolocation.clearWatch(watchId);
        watchId = null;
    }

    const lat = props.customerLat;
    const lng = props.customerLng;

    await fetch('/courier/location/update', {
        method: 'POST',
        headers: {
            'Content-Type':  'application/json',
            'Accept':        'application/json',
            'X-CSRF-TOKEN':  csrf(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
            latitude:    lat,
            longitude:   lng,
            delivery_id: props.deliveryId,
        }),
    });

    onCourierMoved(lat, lng);
}

defineExpose({ simulateArrival });

// ── Customer side: subscribe via Echo ──────────────────────────────────────
function startEchoListener() {
    if (!window.Echo) {
        startPolling();
        return;
    }

    echoChannel = window.Echo
        .private(`order.${props.orderId}`)
        .listen('.CourierLocationUpdated', (e) => {
            onCourierMoved(e.latitude, e.longitude);
        });
}

// ── Fallback polling ────────────────────────────────────────────────────────
function startPolling() {
    async function poll() {
        try {
            const res  = await fetch(`/courier/location/${props.orderId}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await res.json();
            if (data.latitude && data.longitude) {
                onCourierMoved(data.latitude, data.longitude);
            }
        } catch {}
    }
    poll();
    pollTimer = setInterval(poll, 8000);
}

// ── Lifecycle ───────────────────────────────────────────────────────────────
onMounted(async () => {
    const L = await import('leaflet');
    _L = L;

    const cLat = props.courierLat  ?? props.customerLat ?? -8.670458;
    const cLng = props.courierLng  ?? props.customerLng ?? 115.212629;

    map = L.map(mapEl.value, {
        zoomControl:       true,
        attributionControl: false,
        scrollWheelZoom:   true,
    }).setView([cLat, cLng], 14);

    L.tileLayer(
        import.meta.env.VITE_MAP_TILE_URL ?? 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
        { maxZoom: 19 }
    ).addTo(map);

    // Customer marker (destination)
    if (props.customerLat && props.customerLng) {
        customerMarker = L.marker([props.customerLat, props.customerLng], {
            icon: makeIcon(L, CUSTOMER_SVG, [32, 40]),
        }).addTo(map).bindPopup('Lokasi Anda');
    }

    // Branch marker
    if (props.branchLat && props.branchLng) {
        branchMarker = L.marker([props.branchLat, props.branchLng], {
            icon: makeIcon(L, BRANCH_SVG, [32, 40]),
        }).addTo(map).bindPopup('Cabang Hi Wash');
    }

    // Initial courier marker
    if (props.courierLat && props.courierLng) {
        currentPos    = { lat: props.courierLat, lng: props.courierLng };
        targetPos     = { ...currentPos };
        courierMarker = L.marker([props.courierLat, props.courierLng], {
            icon: makeIcon(L, COURIER_SVG),
        }).addTo(map).bindPopup('Kurir');

        await drawRoute(props.courierLat, props.courierLng);
        animateCourier();
    }

    // Fit bounds
    const points = [];
    if (props.courierLat)  points.push([props.courierLat,  props.courierLng]);
    if (props.customerLat) points.push([props.customerLat, props.customerLng]);
    if (props.branchLat)   points.push([props.branchLat,   props.branchLng]);
    if (points.length > 1) map.fitBounds(points, { padding: [40, 40] });

    // Start tracking
    if (props.isCourier) {
        startGPSStream();
    } else {
        startEchoListener();
    }

    // CRITICAL: Fix for grey/broken map loading issue
    setTimeout(() => {
        if (map) {
            map.invalidateSize();
        }
    }, 400);
});

// Update branch marker when branch changes
watch([() => props.branchLat, () => props.branchLng], ([lat, lng]) => {
    if (!_L || !map || !lat || !lng) return;
    if (branchMarker) map.removeLayer(branchMarker);
    branchMarker = _L.marker([lat, lng], {
        icon: makeIcon(_L, BRANCH_SVG, [32, 40]),
    }).addTo(map).bindPopup('Cabang Hi Wash');

    // Recalculate route from courier to customer when branch changes
    if (currentPos.lat) drawRoute(currentPos.lat, currentPos.lng);
});

onUnmounted(() => {
    if (watchId !== null)  navigator.geolocation?.clearWatch(watchId);
    if (pollTimer)         clearInterval(pollTimer);
    if (animFrame)         cancelAnimationFrame(animFrame);
    if (echoChannel)       window.Echo?.leave(`order.${props.orderId}`);
    if (map)               map.remove();
});
</script>

<template>
    <div class="relative rounded-xl overflow-hidden" :style="{ height }">
        <div ref="mapEl" class="w-full h-full"></div>

        <!-- Legend -->
        <div class="absolute bottom-3 left-3 z-[999] bg-white/90 backdrop-blur-sm rounded-xl px-3 py-2 shadow-lg border border-white/50 flex flex-col gap-1">
            <div class="flex items-center gap-2 text-[9px] font-black text-gray-700 uppercase tracking-wider">
                <span class="w-3 h-3 rounded-full bg-[#E30613] inline-block"></span> Kurir
            </div>
            <div class="flex items-center gap-2 text-[9px] font-black text-gray-700 uppercase tracking-wider">
                <span class="w-3 h-3 rounded-full bg-blue-500 inline-block"></span> Lokasi Anda
            </div>
            <div v-if="branchLat" class="flex items-center gap-2 text-[9px] font-black text-gray-700 uppercase tracking-wider">
                <span class="w-3 h-3 rounded-full bg-amber-400 inline-block"></span> Cabang
            </div>
        </div>

        <!-- Live badge -->
        <div v-if="!isCourier" class="absolute top-3 right-3 z-[999]">
            <span class="flex items-center gap-1.5 text-[9px] font-black text-white bg-[#E30613] px-2 py-1 rounded-full shadow-lg">
                <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                LIVE
            </span>
        </div>
    </div>
</template>
