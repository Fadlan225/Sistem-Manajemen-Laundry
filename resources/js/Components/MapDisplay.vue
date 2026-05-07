<script setup>
/**
 * MapDisplay.vue
 * Read-only map that shows a saved location with a marker.
 * Props: lat, lng, address (label for popup), height
 */
import { ref, onMounted, onUnmounted, watch } from 'vue';
import 'leaflet/dist/leaflet.css';

const props = defineProps({
    lat:     { type: Number, required: true },
    lng:     { type: Number, required: true },
    address: { type: String, default: '' },
    label:   { type: String, default: 'Lokasi' },
    height:  { type: String, default: '220px' },
    zoom:    { type: Number, default: 15 },
});

const mapEl     = ref(null);
const isLoading = ref(true);

let map    = null;
let marker = null;

const TILE_URL = import.meta.env.VITE_MAP_TILE_URL
    || 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';

onMounted(async () => {
    const L = await import('leaflet');

    map = L.map(mapEl.value, {
        zoomControl:       true,
        scrollWheelZoom:   false,
        dragging:          true,
        doubleClickZoom:   false,
    }).setView([props.lat, props.lng], props.zoom);

    L.tileLayer(TILE_URL, {
        attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        maxZoom: 19,
    }).addTo(map);

    const icon = L.divIcon({
        html: `<div style="background:#E30613;width:22px;height:22px;border-radius:50% 50% 50% 0;transform:rotate(-45deg);border:3px solid white;box-shadow:0 2px 8px rgba(0,0,0,0.35)"></div>`,
        iconSize:   [22, 22],
        iconAnchor: [11, 22],
        className:  '',
    });

    marker = L.marker([props.lat, props.lng], { icon })
        .addTo(map)
        .bindPopup(`<b style="font-size:11px;">${props.label}</b>${props.address ? '<br><span style="font-size:10px;color:#666">' + props.address + '</span>' : ''}`)
        .openPopup();

    // CRITICAL: Fix for grey/broken map loading issue
    setTimeout(() => {
        isLoading.value = false;
        setTimeout(() => {
            if (map) map.invalidateSize();
        }, 100);
    }, 400);
});

onUnmounted(() => {
    if (map) { map.remove(); map = null; }
});

watch(() => [props.lat, props.lng], ([la, lo]) => {
    if (map && marker && la && lo) {
        map.setView([la, lo], props.zoom);
        marker.setLatLng([la, lo]);
    }
});
</script>

<template>
    <div class="map-display-wrapper w-full h-full">
        <div v-if="isLoading" :style="{ height }" class="flex items-center justify-center bg-gray-100 rounded-2xl">
            <i class="fas fa-spinner fa-spin text-xl text-[#E30613]"></i>
        </div>

        <div v-show="!isLoading"
             ref="mapEl"
             :style="{ height }"
             class="rounded-2xl overflow-hidden border border-gray-200 shadow-sm"
        ></div>
    </div>
</template>
