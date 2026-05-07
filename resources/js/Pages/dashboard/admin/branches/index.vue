<script setup>
import 'leaflet/dist/leaflet.css';
import { ref, onMounted, onUnmounted } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import DashboardLayout from '@/Layouts/dashboard.vue';
import MapPicker from '@/Components/MapPicker.vue';
import { Head } from '@inertiajs/vue3';

const props = defineProps({
    auth:     Object,
    branches: { type: Array, default: () => [] },
});

// ── Form state ─────────────────────────────────────────────────────────────
const createForm = useForm({
    name:      '',
    address:   '',
    phone:     '',
    latitude:  null,
    longitude: null,
    is_active: true,
});

const editingBranch = ref(null);
const editForm = useForm({
    name:      '',
    address:   '',
    phone:     '',
    latitude:  null,
    longitude: null,
    is_active: true,
});

const showCreateForm = ref(false);
const deleteTarget   = ref(null);

function openEdit(branch) {
    editingBranch.value = branch;
    editForm.name      = branch.name;
    editForm.address   = branch.address;
    editForm.phone     = branch.phone ?? '';
    editForm.latitude  = branch.latitude;
    editForm.longitude = branch.longitude;
    editForm.is_active = branch.is_active;
}

function submitCreate() {
    createForm.post(route('admin.branches.store'), {
        onSuccess: () => {
            createForm.reset();
            showCreateForm.value = false;
        },
    });
}

function submitEdit() {
    editForm.put(route('admin.branches.update', editingBranch.value.id), {
        onSuccess: () => { editingBranch.value = null; },
    });
}

function confirmDelete(branch) {
    deleteTarget.value = branch;
}

function doDelete() {
    router.delete(route('admin.branches.destroy', deleteTarget.value.id), {
        onSuccess: () => { deleteTarget.value = null; },
    });
}

const formatRupiah = (v) => 'Rp' + new Intl.NumberFormat('id-ID').format(v ?? 0);
</script>

<template>
    <Head title="Manajemen Cabang" />

    <DashboardLayout :auth="auth">
        <div class="p-6 max-w-6xl mx-auto space-y-6">

            <!-- Header -->
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-black text-text tracking-tight">Manajemen Cabang</h1>
                    <p class="text-xs text-muted font-bold mt-0.5">Kelola lokasi outlet Hi Wash di peta</p>
                </div>
                <button
                    @click="showCreateForm = !showCreateForm"
                    class="flex items-center gap-2 px-4 py-2.5 bg-[#E30613] text-white text-xs font-black uppercase tracking-widest rounded-xl shadow-lg shadow-red-500/20 hover:bg-black transition-all active:scale-95"
                >
                    <i class="fas fa-plus"></i>
                    <span>Tambah Cabang</span>
                </button>
            </div>

            <!-- Create Form -->
            <div v-if="showCreateForm" class="bg-surface border border-border rounded-2xl p-6 shadow-sm space-y-4">
                <h2 class="text-sm font-black text-text uppercase tracking-wide">Cabang Baru</h2>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="text-[10px] font-black text-muted uppercase tracking-wider block mb-1">Nama Cabang *</label>
                        <input v-model="createForm.name" type="text" placeholder="Hi Wash – Pusat"
                            class="w-full border border-border rounded-lg px-3 py-2.5 text-sm font-bold focus:ring-1 focus:ring-[#E30613] outline-none" />
                        <p v-if="createForm.errors.name" class="text-[10px] text-red-500 mt-1">{{ createForm.errors.name }}</p>
                    </div>
                    <div>
                        <label class="text-[10px] font-black text-muted uppercase tracking-wider block mb-1">No. Telepon</label>
                        <input v-model="createForm.phone" type="text" placeholder="0812-3456-7890"
                            class="w-full border border-border rounded-lg px-3 py-2.5 text-sm font-bold focus:ring-1 focus:ring-[#E30613] outline-none" />
                    </div>
                </div>

                <div>
                    <label class="text-[10px] font-black text-muted uppercase tracking-wider block mb-1">Alamat *</label>
                    <textarea v-model="createForm.address" rows="2" placeholder="Jl. Contoh No.1, Kota..."
                        class="w-full border border-border rounded-lg px-3 py-2.5 text-sm font-bold focus:ring-1 focus:ring-[#E30613] outline-none resize-none"></textarea>
                    <p v-if="createForm.errors.address" class="text-[10px] text-red-500 mt-1">{{ createForm.errors.address }}</p>
                </div>

                <!-- Map Picker -->
                <div>
                    <label class="text-[10px] font-black text-muted uppercase tracking-wider block mb-2">
                        Pilih Lokasi di Peta *
                        <span v-if="createForm.latitude" class="text-emerald-500 ml-2">
                            <i class="fas fa-check-circle"></i> Koordinat dipilih
                        </span>
                    </label>
                    <div class="rounded-xl overflow-hidden border border-border">
                        <MapPicker
                            :lat="createForm.latitude"
                            :lng="createForm.longitude"
                            :address="createForm.address"
                            height="280px"
                            @update:lat="v => createForm.latitude = v"
                            @update:lng="v => createForm.longitude = v"
                            @update:address="v => createForm.address = v"
                        />
                    </div>
                    <p v-if="createForm.errors.latitude" class="text-[10px] text-red-500 mt-1">{{ createForm.errors.latitude }}</p>
                </div>

                <div class="flex items-center gap-3 pt-2">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" v-model="createForm.is_active" class="rounded text-[#E30613]">
                        <span class="text-xs font-bold text-text">Aktif</span>
                    </label>
                </div>

                <div class="flex gap-3 pt-2">
                    <button @click="showCreateForm = false" type="button"
                        class="px-6 py-2.5 border border-border rounded-xl text-xs font-black text-muted hover:bg-container transition-all">
                        Batal
                    </button>
                    <button @click="submitCreate" type="button"
                        :disabled="createForm.processing"
                        class="px-6 py-2.5 bg-[#E30613] text-white rounded-xl text-xs font-black uppercase tracking-wider shadow-md hover:bg-black transition-all disabled:opacity-50">
                        <i v-if="createForm.processing" class="fas fa-spinner fa-spin mr-1"></i>
                        Simpan Cabang
                    </button>
                </div>
            </div>

            <!-- Branch List -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div v-for="branch in branches" :key="branch.id"
                    class="bg-surface border border-border rounded-2xl p-5 shadow-sm space-y-3 relative overflow-hidden">

                    <!-- Status badge -->
                    <div class="absolute top-4 right-4">
                        <span class="text-[9px] font-black uppercase tracking-widest px-2 py-1 rounded-full"
                            :class="branch.is_active ? 'bg-emerald-50 text-emerald-600' : 'bg-gray-100 text-gray-400'">
                            {{ branch.is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>

                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 bg-amber-50 text-amber-500 rounded-xl flex items-center justify-center shrink-0">
                            <i class="fas fa-store"></i>
                        </div>
                        <div class="flex-1 min-w-0 pr-16">
                            <h3 class="text-sm font-black text-text truncate">{{ branch.name }}</h3>
                            <p class="text-[11px] text-muted leading-relaxed mt-0.5">{{ branch.address }}</p>
                            <p v-if="branch.phone" class="text-[10px] text-muted mt-1">
                                <i class="fas fa-phone mr-1"></i>{{ branch.phone }}
                            </p>
                        </div>
                    </div>

                    <!-- Coordinates -->
                    <div v-if="branch.latitude && branch.longitude"
                        class="flex items-center gap-2 text-[9px] font-black text-muted bg-container px-3 py-1.5 rounded-lg">
                        <i class="fas fa-map-pin text-[#E30613]"></i>
                        <span>{{ branch.latitude?.toFixed(6) }}, {{ branch.longitude?.toFixed(6) }}</span>
                    </div>
                    <div v-else class="flex items-center gap-2 text-[9px] font-black text-amber-500 bg-amber-50 px-3 py-1.5 rounded-lg">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span>Koordinat belum diatur</span>
                    </div>

                    <!-- Actions -->
                    <div class="flex gap-2 pt-1">
                        <button @click="openEdit(branch)"
                            class="flex-1 py-2 border border-border rounded-lg text-[10px] font-black text-text hover:border-[#E30613] hover:text-[#E30613] transition-all">
                            <i class="fas fa-edit mr-1"></i> Edit
                        </button>
                        <button @click="confirmDelete(branch)"
                            class="px-4 py-2 border border-red-100 rounded-lg text-[10px] font-black text-red-400 hover:bg-red-50 hover:border-red-200 transition-all">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>

                <!-- Empty state -->
                <div v-if="!branches.length"
                    class="col-span-2 bg-surface border border-border rounded-2xl p-12 text-center">
                    <div class="w-16 h-16 bg-gray-50 rounded-2xl flex items-center justify-center mx-auto mb-4">
                        <i class="fas fa-store text-gray-300 text-2xl"></i>
                    </div>
                    <p class="text-sm font-black text-muted">Belum ada cabang.</p>
                    <p class="text-xs text-muted mt-1">Klik "Tambah Cabang" untuk mulai.</p>
                </div>
            </div>
        </div>

        <!-- Edit Modal -->
        <Teleport to="body">
            <transition enter-active-class="duration-200 ease-out" enter-from-class="opacity-0" enter-to-class="opacity-100"
                        leave-active-class="duration-150" leave-from-class="opacity-100" leave-to-class="opacity-0">
                <div v-if="editingBranch" class="fixed inset-0 z-[200] flex items-center justify-center px-4 overflow-y-auto py-8">
                    <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="editingBranch = null"></div>

                    <div class="relative bg-surface w-full max-w-lg rounded-2xl shadow-2xl overflow-hidden space-y-5 p-6">
                        <h2 class="text-sm font-black text-text">Edit: {{ editingBranch.name }}</h2>

                        <div class="grid grid-cols-1 gap-4">
                            <input v-model="editForm.name" type="text" placeholder="Nama Cabang"
                                class="border border-border rounded-lg px-3 py-2.5 text-sm font-bold focus:ring-1 focus:ring-[#E30613] outline-none w-full" />
                            <input v-model="editForm.phone" type="text" placeholder="Telepon"
                                class="border border-border rounded-lg px-3 py-2.5 text-sm font-bold focus:ring-1 focus:ring-[#E30613] outline-none w-full" />
                            <textarea v-model="editForm.address" rows="2" placeholder="Alamat"
                                class="border border-border rounded-lg px-3 py-2.5 text-sm font-bold focus:ring-1 focus:ring-[#E30613] outline-none resize-none w-full"></textarea>
                        </div>

                        <div class="rounded-xl overflow-hidden border border-border">
                            <MapPicker
                                :lat="editForm.latitude"
                                :lng="editForm.longitude"
                                :address="editForm.address"
                                height="240px"
                                @update:lat="v => editForm.latitude = v"
                                @update:lng="v => editForm.longitude = v"
                                @update:address="v => editForm.address = v"
                            />
                        </div>

                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" v-model="editForm.is_active" class="rounded text-[#E30613]">
                            <span class="text-xs font-bold text-text">Aktif</span>
                        </label>

                        <div class="flex gap-3">
                            <button @click="editingBranch = null" type="button"
                                class="flex-1 py-2.5 border border-border rounded-xl text-xs font-black text-muted hover:bg-container">Batal</button>
                            <button @click="submitEdit" type="button"
                                :disabled="editForm.processing"
                                class="flex-[2] py-2.5 bg-[#E30613] text-white rounded-xl text-xs font-black shadow-md hover:bg-black disabled:opacity-50">
                                <i v-if="editForm.processing" class="fas fa-spinner fa-spin mr-1"></i>
                                Simpan
                            </button>
                        </div>
                    </div>
                </div>
            </transition>
        </Teleport>

        <!-- Delete Confirm -->
        <Teleport to="body">
            <transition enter-active-class="duration-200" enter-from-class="opacity-0" enter-to-class="opacity-100"
                        leave-active-class="duration-150" leave-from-class="opacity-100" leave-to-class="opacity-0">
                <div v-if="deleteTarget" class="fixed inset-0 z-[200] flex items-center justify-center px-4">
                    <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="deleteTarget = null"></div>
                    <div class="relative bg-surface w-full max-w-sm rounded-2xl shadow-2xl p-6 space-y-4">
                        <div class="w-12 h-12 bg-red-50 rounded-xl flex items-center justify-center mx-auto">
                            <i class="fas fa-trash text-[#E30613]"></i>
                        </div>
                        <p class="text-center text-sm font-black text-text">Hapus <span class="text-[#E30613]">{{ deleteTarget.name }}</span>?</p>
                        <p class="text-center text-xs text-muted">Tindakan ini tidak dapat dibatalkan.</p>
                        <div class="flex gap-3">
                            <button @click="deleteTarget = null"
                                class="flex-1 py-2.5 border border-border rounded-xl text-xs font-black text-muted hover:bg-container">Batal</button>
                            <button @click="doDelete"
                                class="flex-[2] py-2.5 bg-[#E30613] text-white rounded-xl text-xs font-black shadow-md hover:bg-black">
                                Ya, Hapus
                            </button>
                        </div>
                    </div>
                </div>
            </transition>
        </Teleport>
    </DashboardLayout>
</template>
