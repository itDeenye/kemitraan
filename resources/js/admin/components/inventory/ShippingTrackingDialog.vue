<template>
    <v-dialog v-model="dialog" max-width="760" scrollable>
        <v-card class="rounded-xl">
            <v-card-title
                class="pa-6 pb-4 border-b d-flex align-center justify-space-between"
            >
                <div class="d-flex align-center ga-3">
                    <v-icon color="info" size="28">mdi-map-marker-path</v-icon>
                    <div>
                        <div class="text-h6 font-weight-bold text-primary">
                            Tracking Pengiriman
                        </div>
                        <div class="text-caption text-medium-emphasis">
                            {{ order?.code || "Memuat tracking pengiriman..." }}
                        </div>
                    </div>
                </div>
                <v-btn
                    icon="mdi-close"
                    variant="text"
                    color="medium-emphasis"
                    density="comfortable"
                    @click="close"
                />
            </v-card-title>

            <v-card-text class="pa-6" style="max-height: 70vh">
                <div v-if="loading" class="d-flex justify-center py-12">
                    <v-progress-circular
                        indeterminate
                        color="primary"
                        size="48"
                    />
                </div>

                <template v-else-if="shippingTracking && tracking">
                    <v-card variant="outlined" class="rounded-lg pa-4 mb-5">
                        <v-row>
                            <v-col cols="12" sm="6">
                                <div class="text-caption text-medium-emphasis">
                                    Nomor Resi / AWB
                                </div>
                                <div class="font-weight-bold text-body-1">
                                    {{
                                        trackingDetails.awb ||
                                        shippingTracking.tracking_number ||
                                        "-"
                                    }}
                                </div>
                            </v-col>
                            <v-col cols="12" sm="6">
                                <div class="text-caption text-medium-emphasis">
                                    Kurir & Layanan
                                </div>
                                <div class="font-weight-medium text-capitalize">
                                    {{ courierLabel }}
                                </div>
                            </v-col>
                            <v-col cols="12" sm="6">
                                <div class="text-caption text-medium-emphasis">
                                    Order ID
                                </div>
                                <div class="font-weight-medium">
                                    {{
                                        trackingDetails.order_id ||
                                        shippingTracking.order_id ||
                                        "-"
                                    }}
                                </div>
                            </v-col>
                            <v-col cols="12" sm="6">
                                <div
                                    class="text-caption text-medium-emphasis mb-1"
                                >
                                    Status Terakhir
                                </div>
                                <v-chip
                                    :color="
                                        trackingDetails.delivered
                                            ? 'success'
                                            : 'info'
                                    "
                                    size="small"
                                    variant="tonal"
                                    class="font-weight-medium"
                                >
                                    {{ latestStatus }}
                                </v-chip>
                            </v-col>
                            <v-col
                                v-if="trackingDetails.estimation"
                                cols="12"
                                sm="6"
                            >
                                <div class="text-caption text-medium-emphasis">
                                    Estimasi
                                </div>
                                <div class="font-weight-medium">
                                    {{ trackingDetails.estimation }}
                                </div>
                            </v-col>
                            <v-col
                                v-if="trackingDetails.delivered_at"
                                cols="12"
                                sm="6"
                            >
                                <div class="text-caption text-medium-emphasis">
                                    Waktu Diterima
                                </div>
                                <div class="font-weight-medium">
                                    {{
                                        formatDateTime(
                                            trackingDetails.delivered_at,
                                        )
                                    }}
                                </div>
                            </v-col>
                        </v-row>
                    </v-card>

                    <!-- Bukti Serah Terima & Dokumentasi Khusus (POD / POP) jika tersedia -->
                    <v-card
                        v-if="podProofItems.length > 0"
                        variant="outlined"
                        class="rounded-lg pa-4 mb-5"
                    >
                        <div
                            class="text-subtitle-2 font-weight-bold mb-3 d-flex align-center ga-2"
                        >
                            <v-icon size="18" color="success">
                                mdi-camera
                            </v-icon>
                            <span>Bukti Serah Terima & Dokumentasi</span>
                        </div>
                        <div class="d-flex flex-wrap ga-4">
                            <div
                                v-for="item in podProofItems"
                                :key="item.key"
                                class="d-flex flex-column ga-1"
                            >
                                <div class="text-caption text-medium-emphasis">
                                    {{ item.label }}
                                </div>
                                <div
                                    class="tracking-image-thumb rounded-lg overflow-hidden border"
                                    :class="{ 'bg-white': item.contain }"
                                    role="button"
                                    tabindex="0"
                                    @click="
                                        openImagePreview(
                                            item.url,
                                            item.previewTitle,
                                        )
                                    "
                                    @keyup.enter="
                                        openImagePreview(
                                            item.url,
                                            item.previewTitle,
                                        )
                                    "
                                >
                                    <v-img
                                        :src="item.url"
                                        width="90"
                                        height="90"
                                        :cover="!item.contain"
                                        :alt="item.previewTitle"
                                    >
                                        <template #placeholder>
                                            <div
                                                class="d-flex align-center justify-center fill-height"
                                            >
                                                <v-progress-circular
                                                    indeterminate
                                                    size="20"
                                                    width="2"
                                                    color="primary"
                                                />
                                            </div>
                                        </template>
                                        <template #error>
                                            <div
                                                class="tracking-preview-fallback"
                                            >
                                                <v-icon
                                                    icon="mdi-image-broken-variant"
                                                    size="24"
                                                />
                                            </div>
                                        </template>
                                    </v-img>
                                    <div class="tracking-image-overlay">
                                        <v-icon
                                            icon="mdi-magnify-plus-outline"
                                            size="22"
                                            color="white"
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </v-card>

                    <!-- Foto Lampiran Global jika detail ada gambar namun tidak terikat ke milestone history -->
                    <v-card
                        v-if="fallbackUris.length > 0"
                        variant="outlined"
                        class="rounded-lg pa-4 mb-5"
                    >
                        <div
                            class="text-subtitle-2 font-weight-bold mb-3 d-flex align-center ga-2"
                        >
                            <v-icon size="18" color="info">
                                mdi-image-multiple-outline
                            </v-icon>
                            <span>Foto Lampiran Pengiriman</span>
                        </div>
                        <div class="d-flex flex-wrap ga-2">
                            <div
                                v-for="(img, idx) in fallbackUris"
                                :key="`${img}-${idx}`"
                                class="tracking-image-thumb rounded-lg overflow-hidden border"
                                role="button"
                                tabindex="0"
                                @click="
                                    openImagePreview(
                                        img,
                                        `Foto Lampiran #${idx + 1}`,
                                    )
                                "
                                @keyup.enter="
                                    openImagePreview(
                                        img,
                                        `Foto Lampiran #${idx + 1}`,
                                    )
                                "
                            >
                                <v-img
                                    :src="img"
                                    width="72"
                                    height="72"
                                    cover
                                    :alt="`Foto Lampiran #${idx + 1}`"
                                >
                                    <template #placeholder>
                                        <div
                                            class="d-flex align-center justify-center fill-height"
                                        >
                                            <v-progress-circular
                                                indeterminate
                                                size="18"
                                                width="2"
                                                color="primary"
                                            />
                                        </div>
                                    </template>
                                    <template #error>
                                        <div class="tracking-preview-fallback">
                                            <v-icon
                                                icon="mdi-image-broken-variant"
                                                size="20"
                                            />
                                        </div>
                                    </template>
                                </v-img>
                                <div class="tracking-image-overlay">
                                    <v-icon
                                        icon="mdi-magnify-plus-outline"
                                        size="20"
                                        color="white"
                                    />
                                </div>
                            </div>
                        </div>
                    </v-card>

                    <h3 class="text-subtitle-1 font-weight-bold mb-3">
                        Riwayat Tracking
                    </h3>
                    <v-card
                        variant="outlined"
                        class="rounded-lg overflow-hidden"
                    >
                        <v-list v-if="trackingHistories.length" lines="three">
                            <template
                                v-for="(history, index) in trackingHistories"
                                :key="`${history.status_code}-${history.created_at}-${index}`"
                            >
                                <v-list-item class="py-3">
                                    <template #prepend>
                                        <v-avatar
                                            :color="
                                                trackingIconColor(
                                                    history,
                                                    index,
                                                )
                                            "
                                            variant="tonal"
                                            size="36"
                                        >
                                            <v-icon size="20">
                                                {{
                                                    trackingIcon(history, index)
                                                }}
                                            </v-icon>
                                        </v-avatar>
                                    </template>
                                    <v-list-item-title
                                        class="font-weight-bold text-wrap"
                                    >
                                        {{
                                            history.status ||
                                            "Status pengiriman diperbarui"
                                        }}
                                    </v-list-item-title>
                                    <v-list-item-subtitle
                                        v-if="
                                            history.receiver || history.driver
                                        "
                                        class="text-wrap mt-1"
                                    >
                                        <span v-if="history.receiver"
                                            >Penerima:
                                            {{ history.receiver }}</span
                                        >
                                        <span
                                            v-if="
                                                history.receiver &&
                                                history.driver
                                            "
                                        >
                                            ·
                                        </span>
                                        <span v-if="history.driver"
                                            >Kurir: {{ history.driver }}</span
                                        >
                                    </v-list-item-subtitle>
                                    <div
                                        class="text-caption text-medium-emphasis mt-1"
                                    >
                                        {{ formatDateTime(history.created_at) }}
                                    </div>

                                    <!-- Foto Bukti Riwayat (Conditional jika tersedia) -->
                                    <div
                                        v-if="
                                            getHistoryImages(history).length > 0
                                        "
                                        class="d-flex flex-wrap ga-2 mt-3"
                                    >
                                        <div
                                            v-for="(
                                                img, imgIdx
                                            ) in getHistoryImages(history)"
                                            :key="`${img}-${imgIdx}`"
                                            class="tracking-image-thumb rounded-lg overflow-hidden border"
                                            role="button"
                                            tabindex="0"
                                            @click="
                                                openImagePreview(
                                                    img,
                                                    history.status ||
                                                        'Foto Bukti Tracking',
                                                )
                                            "
                                            @keyup.enter="
                                                openImagePreview(
                                                    img,
                                                    history.status ||
                                                        'Foto Bukti Tracking',
                                                )
                                            "
                                        >
                                            <v-img
                                                :src="img"
                                                width="68"
                                                height="68"
                                                cover
                                                :alt="
                                                    history.status ||
                                                    'Foto Bukti Tracking'
                                                "
                                            >
                                                <template #placeholder>
                                                    <div
                                                        class="d-flex align-center justify-center fill-height"
                                                    >
                                                        <v-progress-circular
                                                            indeterminate
                                                            size="18"
                                                            width="2"
                                                            color="primary"
                                                        />
                                                    </div>
                                                </template>
                                                <template #error>
                                                    <div
                                                        class="tracking-preview-fallback"
                                                    >
                                                        <v-icon
                                                            icon="mdi-image-broken-variant"
                                                            size="20"
                                                        />
                                                    </div>
                                                </template>
                                            </v-img>
                                            <div class="tracking-image-overlay">
                                                <v-icon
                                                    icon="mdi-magnify-plus-outline"
                                                    size="20"
                                                    color="white"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </v-list-item>
                                <v-divider
                                    v-if="index < trackingHistories.length - 1"
                                />
                            </template>
                        </v-list>
                        <div
                            v-else
                            class="text-center pa-8 text-medium-emphasis"
                        >
                            Belum ada riwayat perjalanan paket.
                        </div>
                    </v-card>
                </template>
            </v-card-text>

            <v-card-actions class="pa-6 pt-4 border-t">
                <v-btn
                    v-if="canSimulateFinished"
                    variant="outlined"
                    color="warning"
                    prepend-icon="mdi-test-tube"
                    class="text-none"
                    :loading="simulating"
                    @click="simulateFinished"
                >
                    Simulasikan Selesai (Dev)
                </v-btn>
                <v-spacer />
                <v-btn
                    variant="flat"
                    color="primary"
                    class="text-none px-8"
                    @click="close"
                    >Tutup</v-btn
                >
            </v-card-actions>
        </v-card>
    </v-dialog>

    <!-- Dialog Preview Bukti Foto / Gambar (diselaraskan dengan PaymentVerificationDialog) -->
    <v-dialog v-model="imagePreview" max-width="900">
        <v-card class="rounded-xl overflow-hidden">
            <v-card-title
                class="pa-4 d-flex align-center justify-space-between border-b"
            >
                <div class="d-flex align-center ga-2 min-w-0">
                    <v-icon color="primary" size="22">mdi-image-outline</v-icon>
                    <span
                        class="text-subtitle-1 font-weight-bold text-truncate"
                    >
                        {{ previewTitle || "Bukti Foto Pengiriman" }}
                    </span>
                </div>
                <div class="d-flex align-center ga-1">
                    <v-btn
                        v-if="previewImageUrl"
                        icon="mdi-open-in-new"
                        variant="text"
                        density="comfortable"
                        size="small"
                        :href="previewImageUrl"
                        target="_blank"
                        v-tooltip:top="'Buka gambar asli'"
                    />
                    <v-btn
                        icon="mdi-close"
                        variant="text"
                        density="comfortable"
                        @click="imagePreview = false"
                    />
                </div>
            </v-card-title>
            <v-card-text class="tracking-preview-dialog pa-3 pa-sm-5">
                <v-img
                    :src="previewImageUrl"
                    width="100%"
                    max-height="72vh"
                    :cover="false"
                    :alt="previewTitle || 'Bukti Foto Pengiriman'"
                >
                    <template #placeholder>
                        <div
                            class="d-flex fill-height align-center justify-center"
                        >
                            <v-progress-circular
                                indeterminate
                                color="primary"
                            />
                        </div>
                    </template>
                    <template #error>
                        <div class="tracking-preview-fallback py-12">
                            <v-icon icon="mdi-image-broken-variant" size="48" />
                            <span>Gambar gagal dimuat</span>
                        </div>
                    </template>
                </v-img>
            </v-card-text>
        </v-card>
    </v-dialog>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import inventoryService from "@/admin/services/inventory.service";
import { useFormatter } from "@/shared/composables/useFormatter";
import { useSnackbarStore } from "@/shared/stores/snackbar";

interface PodProofItem {
    key: string;
    label: string;
    previewTitle: string;
    url: string;
    contain?: boolean;
}

const emit = defineEmits<{ success: [] }>();
const { formatDateTime } = useFormatter();
const snackbar = useSnackbarStore();

const dialog = ref(false);
const loading = ref(false);
const simulating = ref(false);
const order = ref<any>(null);
const tracking = ref<any>(null);

const imagePreview = ref(false);
const previewImageUrl = ref("");
const previewTitle = ref("");

const trackingDetails = computed(() => tracking.value?.details || {});
const shippingTracking = computed(
    () => order.value?.tracking || order.value?.shipping,
);
const trackingHistories = computed<any[]>(() =>
    Array.isArray(tracking.value?.histories) ? tracking.value.histories : [],
);
const latestStatus = computed(() => {
    if (trackingDetails.value.delivered) return "Terkirim";
    return trackingHistories.value[0]?.status || "Dalam Pengiriman";
});
const courierLabel = computed(() => {
    const courier =
        trackingDetails.value.service || shippingTracking.value?.courier;
    const service =
        trackingDetails.value.service_name || shippingTracking.value?.service;
    return [courier, service].filter(Boolean).join(" - ") || "-";
});

const getHistoryImages = (history: any): string[] => {
    if (!Array.isArray(history?.images)) return [];
    return history.images.filter(
        (img: unknown): img is string =>
            typeof img === "string" && img.length > 0,
    );
};

const podProofItems = computed<PodProofItem[]>(() => {
    const images = trackingDetails.value?.images;
    if (!images) return [];

    return [
        {
            key: "camera_img",
            label: "Foto Penyerahan",
            previewTitle: "Foto Penyerahan Paket",
            url: images.camera_img,
        },
        {
            key: "signature_img",
            label: "Tanda Tangan",
            previewTitle: "Tanda Tangan Penerima",
            url: images.signature_img,
            contain: true,
        },
        {
            key: "pop_img",
            label: "Bukti Pick Up",
            previewTitle: "Bukti Pick Up Paket",
            url: images.pop_img,
        },
    ].filter(
        (item): item is PodProofItem =>
            typeof item.url === "string" && item.url.length > 0,
    );
});

const hasHistoryImages = computed(() =>
    trackingHistories.value.some((h) => getHistoryImages(h).length > 0),
);

const fallbackUris = computed<string[]>(() => {
    if (hasHistoryImages.value) return [];
    const uris = trackingDetails.value?.images?.uris;
    if (!Array.isArray(uris)) return [];
    return uris.filter(
        (uri: unknown): uri is string =>
            typeof uri === "string" && uri.length > 0,
    );
});

const openImagePreview = (url: string, title?: string) => {
    if (!url) return;
    previewImageUrl.value = url;
    previewTitle.value = title || "Bukti Foto Pengiriman";
    imagePreview.value = true;
};

const trackingIcon = (history: any, index: number) => {
    const status = String(history?.status || "").toLowerCase();
    if (
        history?.status_code === 200 ||
        /delivered|diterima|terkirim/.test(status)
    ) {
        return "mdi-check-circle-outline";
    }
    if (/courier|kurir|delivery|dikirim|transit/.test(status) || index === 0) {
        return "mdi-truck-fast";
    }
    if (/pickup|picked|manifest|shipment|received|paket/.test(status)) {
        return "mdi-package-variant-closed";
    }
    return "mdi-map-marker-outline";
};

const trackingIconColor = (history: any, index: number) => {
    const icon = trackingIcon(history, index);
    if (icon === "mdi-check-circle-outline") return "success";
    if (icon === "mdi-truck-fast") return "info";
    return "primary";
};
const canSimulateFinished = computed(
    () =>
        order.value?.actions?.can_simulate_finished === true &&
        !!shippingTracking.value?.order_id,
);

const callbackDateTime = () =>
    new Date().toISOString().slice(0, 19).replace("T", " ");

const load = async (id: number) => {
    loading.value = true;
    try {
        const [detailResponse, trackingResponse] = await Promise.all([
            inventoryService.getShipmentDetail(id),
            inventoryService.trackExpressShipment(id),
        ]);
        order.value = detailResponse.data?.data || detailResponse.data;
        tracking.value = trackingResponse.data?.data || trackingResponse.data;
    } catch (error: any) {
        snackbar.showMessage(
            error.response?.data?.message ||
                "Gagal memuat tracking pengiriman.",
            "error",
        );
        close();
    } finally {
        loading.value = false;
    }
};

const open = async (id: number) => {
    dialog.value = true;
    imagePreview.value = false;
    previewImageUrl.value = "";
    previewTitle.value = "";
    order.value = null;
    tracking.value = null;
    await load(id);
};

const simulateFinished = async () => {
    if (!canSimulateFinished.value) return;

    simulating.value = true;
    const eventTime = callbackDateTime();
    const awb =
        shippingTracking.value.tracking_number ||
        `DEV-AWB-${order.value.id}-${Date.now()}`;

    try {
        await inventoryService.simulateStcFinishedPackage({
            order_id: shippingTracking.value.order_id,
            awb,
            date: eventTime,
            finished_at: eventTime,
        });
        snackbar.showMessage(
            "Simulasi finished_packages berhasil diproses.",
            "success",
        );
        await load(order.value.id);
        emit("success");
    } catch (error: any) {
        snackbar.showMessage(
            error.response?.data?.message ||
                "Simulasi status pengiriman belum berhasil.",
            "error",
        );
    } finally {
        simulating.value = false;
    }
};

const close = () => {
    dialog.value = false;
    imagePreview.value = false;
};

defineExpose({ open });
</script>

<style scoped>
.tracking-image-thumb {
    position: relative;
    cursor: pointer;
    outline: none;
    background: rgb(var(--v-theme-surface-variant));
    transition:
        transform 0.2s ease,
        box-shadow 0.2s ease;
}

.tracking-image-thumb:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 10px rgba(0, 0, 0, 0.12);
}

.tracking-image-overlay {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(0, 0, 0, 0.38);
    opacity: 0;
    transition: opacity 0.2s ease;
    border-radius: inherit;
}

.tracking-image-thumb:hover .tracking-image-overlay,
.tracking-image-thumb:focus-visible .tracking-image-overlay {
    opacity: 1;
}

.tracking-preview-dialog {
    background: rgb(var(--v-theme-surface-variant));
    min-height: 240px;
}

.tracking-preview-fallback {
    display: flex;
    width: 100%;
    height: 100%;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    gap: 8px;
    color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
    font-size: 12px;
}
</style>
