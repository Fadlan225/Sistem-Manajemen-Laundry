<script setup>
/**
 * MapPicker.vue
 * Interactive map that lets users click to set a location.
 * Emits: update:lat, update:lng, update:address
 * Props: lat, lng, address (all optional initial values)
 */
import { ref, onMounted, onUnmounted, watch } from 'vue';
import 'leaflet/dist/leaflet.css';

const props = defineProps({
    lat:     { type: Number, default: null },
    lng:     { type: Number, default: null },
    address: { type: String, default: '' },
    height:  { type: String, default: '320px' },
});

const emit = defineEmits(['update:lat', 'update:lng', 'update:address']);

const mapEl      = ref(null);
const isLoading  = ref(true);
const isGeoloc   = ref(false);
const geoError   = ref('');
const addrLoading= ref(false);

// Search Feature
const searchQuery = ref('');
const searchResults = ref([]);
const isSearching = ref(false);
let searchTimer = null;

// Default: Samarinda, Kalimantan Timur
const DEFAULT_LAT = -0.5022;
const DEFAULT_LNG = 117.1536;

let map    = null;
let marker = null;
let debounceTimer = null;

const TILE_URL = import.meta.env.VITE_MAP_TILE_URL
    || 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
const NOMINATIM_URL = import.meta.env.VITE_NOMINATIM_URL
    || 'https://nominatim.openstreetmap.org';

async function reverseGeocode(lat, lng) {
    addrLoading.value = true;
    try {
        const res = await fetch(
            `${NOMINATIM_URL}/reverse?lat=${lat}&lon=${lng}&format=json`,
            { headers: { 'Accept-Language': 'id' } }
        );
        const data = await res.json();
        if (data?.display_name) {
            emit('update:address', data.display_name);
            searchQuery.value = data.display_name; // Sync search query with actual address
        }
    } catch (e) {
        // silently fail
    } finally {
        addrLoading.value = false;
    }
}

async function handleSearchInput() {
    if (searchQuery.value.length < 3) {
        searchResults.value = [];
        return;
    }

    clearTimeout(searchTimer);
    searchTimer = setTimeout(async () => {
        isSearching.value = true;
        try {
            // Use our local proxy to avoid CORS issues
            let url = `/api/search-proxy?q=${encodeURIComponent(searchQuery.value)}`;
            
            if (map) {
                const center = map.getCenter();
                url += `&lat=${center.lat}&lng=${center.lng}`;
            }

            const res = await fetch(url);
            const data = await res.json();
            
            // Format Photon results to match our expectations
            searchResults.value = (data.features || []).map(f => ({
                place_id: f.properties.osm_id + '-' + f.properties.osm_key,
                display_name: [
                    f.properties.name,
                    f.properties.street,
                    f.properties.district,
                    f.properties.city,
                    f.properties.state
                ].filter(Boolean).join(', '),
                lat: f.geometry.coordinates[1],
                lon: f.geometry.coordinates[0],
                name: f.properties.name || f.properties.street || 'Lokasi Terpilih'
            }));
        } catch (e) {
            searchResults.value = [];
        } finally {
            isSearching.value = false;
        }
    }, 400);
}

function selectSearchResult(result) {
    const lat = parseFloat(result.lat);
    const lng = parseFloat(result.lon);
    
    map.setView([lat, lng], 17); // Zoom closer on selection
    handleLocationSelect(lat, lng);
    
    searchQuery.value = result.display_name;
    searchResults.value = [];
}

function setMarker(lat, lng, doGeocode = true) {
    emit('update:lat', lat);
    emit('update:lng', lng);

    if (marker) {
        marker.setLatLng([lat, lng]);
    } else {
        import('leaflet').then(L => {
            const icon = L.divIcon({
                html: `<div style="background:#E30613;width:24px;height:24px;border-radius:50% 50% 50% 0;transform:rotate(-45deg);border:3px solid white;box-shadow:0 4px 12px rgba(0,0,0,0.3);display:flex;items:center;justify:center;"><i class="fas fa-store" style="transform:rotate(45deg);color:white;font-size:10px;"></i></div>`,
                iconSize:   [24, 24],
                iconAnchor: [12, 24],
                className:  '',
            });
            marker = L.marker([lat, lng], { icon, draggable: true }).addTo(map);
            marker.on('dragend', (e) => {
                const { lat: la, lng: lo } = e.target.getLatLng();
                handleLocationSelect(la, lo);
            });
        });
    }

    if (doGeocode) {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => reverseGeocode(lat, lng), 600);
    }
}

function handleLocationSelect(lat, lng) {
    setMarker(lat, lng, true);
}

function locateUser() {
    if (!navigator.geolocation) {
        geoError.value = 'Browser tidak mendukung geolokasi.';
        return;
    }
    isGeoloc.value = true;
    geoError.value = '';
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            isGeoloc.value = false;
            const { latitude, longitude } = pos.coords;
            map.setView([latitude, longitude], 16);
            handleLocationSelect(latitude, longitude);
        },
        (err) => {
            isGeoloc.value = false;
            geoError.value = 'Gagal mendapatkan lokasi. Coba lagi.';
        },
        { timeout: 10000 }
    );
}

onMounted(async () => {
    const L = await import('leaflet');

    const initLat = props.lat || DEFAULT_LAT;
    const initLng = props.lng || DEFAULT_LNG;
    const initZoom = props.lat ? 16 : 13;

    map = L.map(mapEl.value, { 
        zoomControl: false, // Move zoom control to bottom right
        attributionControl: false 
    }).setView([initLat, initLng], initZoom);

    L.control.zoom({ position: 'bottomright' }).addTo(map);

    L.tileLayer(TILE_URL, {
        maxZoom: 19,
    }).addTo(map);

    if (props.lat && props.lng) {
        setMarker(props.lat, props.lng, false);
    }

    map.on('click', (e) => {
        handleLocationSelect(e.latlng.lat, e.latlng.lng);
    });

    // CRITICAL: Fix for grey/broken map loading issue
    setTimeout(() => {
        if (map) {
            map.invalidateSize();
            isLoading.value = false;
        }
    }, 400);
});

onUnmounted(() => {
    clearTimeout(debounceTimer);
    clearTimeout(searchTimer);
    if (map) { map.remove(); map = null; }
});

watch(() => [props.lat, props.lng], ([la, lo]) => {
    if (la && lo && map) {
        setMarker(la, lo, false);
        map.setView([la, lo], 16);
    }
});
</script>

<template>
    <div class="map-picker-wrapper font-sans">
        <!-- Loading Overlay -->
        <div v-if="isLoading" :style="{ height }" class="flex items-center justify-center bg-gray-100 rounded-2xl border-2 border-dashed border-gray-200">
            <div class="text-center">
                <div class="w-12 h-12 border-4 border-[#E30613]/20 border-t-[#E30613] rounded-full animate-spin mx-auto mb-3"></div>
                <p class="text-xs text-gray-500 font-black uppercase tracking-widest">Inisialisasi Peta...</p>
            </div>
        </div>

        <div v-show="!isLoading" class="relative group">
            <!-- Search Bar Overlay -->
            <div class="absolute top-4 left-4 right-4 z-[1010] max-w-md mx-auto pointer-events-none">
                <div class="relative bg-white/90 backdrop-blur-md rounded-xl shadow-lg border border-white/20 overflow-hidden transition-all focus-within:ring-2 focus-within:ring-[#E30613]/20 pointer-events-auto">
                    <div class="flex items-center px-3 h-10">
                        <i class="fas fa-search text-gray-400 mr-2 text-xs"></i>
                        <input 
                            v-model="searchQuery"
                            @input="handleSearchInput"
                            type="text" 
                            placeholder="Cari alamat atau lokasi..." 
                            class="flex-1 text-[10px] font-bold bg-transparent border-none outline-none focus:ring-0 text-gray-700 placeholder:text-gray-400"
                        />
                        <i v-if="isSearching" class="fas fa-spinner fa-spin text-[#E30613] mr-2 text-xs"></i>
                        <button v-if="searchQuery" @click="searchQuery = ''; searchResults = []" type="button" class="text-gray-400 hover:text-gray-600 transition-colors">
                            <i class="fas fa-times-circle text-sm"></i>
                        </button>
                    </div>

                    <!-- Search Results Dropdown -->
                    <div v-if="searchResults.length > 0" class="border-t border-gray-50 bg-white max-h-60 overflow-y-auto">
                        <button 
                            v-for="res in searchResults" 
                            :key="res.place_id"
                            type="button"
                            @click="selectSearchResult(res)"
                            class="w-full text-left px-4 py-2.5 hover:bg-gray-50 flex gap-3 items-start transition-colors border-b border-gray-50 last:border-0"
                        >
                            <i class="fas fa-location-dot mt-1 text-[#E30613]/60 text-xs"></i>
                            <div>
                                <p class="text-[10px] font-black text-gray-900 leading-tight mb-0.5">{{ res.name }}</p>
                                <p class="text-[8px] text-gray-500 leading-tight line-clamp-2 uppercase font-bold">{{ res.display_name }}</p>
                            </div>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Instruction Overlays (As seen in image) -->
            <div class="absolute top-16 left-4 z-[1010] flex flex-col gap-2 pointer-events-none">
                <button
                    type="button"
                    @click.stop="locateUser"
                    :disabled="isGeoloc"
                    class="bg-white shadow-xl rounded-xl px-3 h-10 flex items-center gap-2 text-gray-700 hover:bg-gray-50 transition-all border border-gray-100 pointer-events-auto active:scale-95 disabled:opacity-60 shadow-red-500/10"
                >
                    <i :class="isGeoloc ? 'fas fa-spinner fa-spin' : 'fas fa-crosshairs text-[#E30613] text-sm'"></i>
                    <span class="text-[10px] font-black uppercase tracking-wider">Gunakan lokasi saya</span>
                </button>
            </div>

            <div class="absolute top-16 left-1/2 -translate-x-1/2 z-[400] pointer-events-none hidden md:block">
                <div class="bg-white/90 backdrop-blur-md shadow-lg rounded-xl px-4 py-2 border border-white flex items-center gap-2">
                    <i class="fas fa-hand-pointer text-[#E30613] animate-bounce"></i>
                    <p class="text-[9px] font-black text-gray-700 uppercase tracking-wider leading-tight">
                        Geser peta untuk memilih lokasi penjemputan<br>yang tepat
                    </p>
                </div>
            </div>

            <!-- Map container -->
            <div ref="mapEl" :style="{ height }" class="rounded-2xl overflow-hidden border border-gray-100 shadow-inner z-0 bg-gray-50"></div>

            <!-- Floating Controls (Right Side) -->
            <div class="absolute right-4 top-1/2 -translate-y-1/2 z-[1010] flex flex-col gap-2">
                <div class="flex flex-col bg-white rounded-xl shadow-xl border border-gray-100 overflow-hidden">
                    <button @click.stop="map.zoomIn()" type="button" class="w-10 h-10 flex items-center justify-center text-gray-600 hover:bg-gray-50 active:bg-gray-100 border-b border-gray-100 transition-colors">
                        <i class="fas fa-plus text-xs"></i>
                    </button>
                    <button @click.stop="map.zoomOut()" type="button" class="w-10 h-10 flex items-center justify-center text-gray-600 hover:bg-gray-50 active:bg-gray-100 transition-colors">
                        <i class="fas fa-minus text-xs"></i>
                    </button>
                </div>
                <button @click.stop="locateUser" type="button" class="w-10 h-10 bg-white rounded-xl shadow-xl border border-gray-100 flex items-center justify-center text-gray-700 hover:bg-gray-50 active:scale-95 transition-all">
                    <i class="fas fa-location-arrow text-xs text-[#E30613]"></i>
                </button>
            </div>

            <!-- Hint overlay (Bottom Center) -->
            <div class="absolute bottom-4 left-1/2 -translate-x-1/2 z-[400] bg-black/70 text-white text-[8px] font-black uppercase tracking-widest px-4 py-1.5 rounded-full backdrop-blur-sm pointer-events-none whitespace-nowrap shadow-xl border border-white/10 hidden sm:block">
                <i class="fas fa-info-circle mr-1.5 text-yellow-400"></i> Ketuk atau geser pin untuk menentukan titik
            </div>
        </div>

        <!-- Geo Error -->
        <transition enter-active-class="transition duration-300 ease-out" enter-from-class="opacity-0 -translate-y-2" enter-to-class="opacity-100 translate-y-0">
            <div v-if="geoError" class="mt-2 bg-red-50 text-red-600 p-2 rounded-lg text-[9px] font-black uppercase tracking-widest flex items-center gap-2 border border-red-100">
                <i class="fas fa-exclamation-triangle"></i> {{ geoError }}
            </div>
        </transition>
    </div>
</template>

