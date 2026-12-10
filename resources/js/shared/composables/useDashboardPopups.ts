import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import api from "@/shared/services/api";
import type { DashboardPopupResponse } from "@/shared/types/dashboard-popup";

export function useDashboardPopups(panel: "admin" | "member") {
    const response = ref<DashboardPopupResponse | null>(null);
    const dismissedIds = ref<string[]>([]);
    const loading = ref(false);
    let request = 0;
    let disposed = false;
    const storageKey = computed(() => response.value
        ? `dny:dashboard-popups:${panel}:${response.value.viewer_id}` : null);
    const popup = computed(() => loading.value ? null
        : response.value?.popups.find(item => !dismissedIds.value.includes(item.id)) ?? null);

    const refresh = async () => {
        const currentRequest = ++request;
        loading.value = true;
        try {
            const { data } = await api.get(`/${panel}/dashboard/popups`);
            if (disposed || currentRequest !== request) return;
            const next = data?.success ? data.data as DashboardPopupResponse : null;
            if (!next || !Array.isArray(next.popups)) {
                response.value = null;
                return;
            }
            const sameDayAndViewer = response.value?.date === next.date
                && response.value?.viewer_id === next.viewer_id;
            response.value = next;
            if (!sameDayAndViewer) dismissedIds.value = [];
            try {
                const saved = JSON.parse(localStorage.getItem(storageKey.value!) || "null");
                if (saved?.date === next.date && Array.isArray(saved.ids)) {
                    dismissedIds.value = saved.ids.filter((id: unknown) => typeof id === "string");
                }
            } catch {
                // Popup tetap bisa ditutup selama sesi ini ketika penyimpanan browser diblokir.
            }
        } catch {
            if (!disposed && currentRequest === request) response.value = null;
        } finally {
            if (!disposed && currentRequest === request) loading.value = false;
        }
    };

    const dismiss = () => {
        if (!popup.value || !response.value) return;
        dismissedIds.value = [...dismissedIds.value, popup.value.id];
        try {
            localStorage.setItem(storageKey.value!, JSON.stringify({
                date: response.value.date, ids: dismissedIds.value,
            }));
        } catch {
            // Jangan menghalangi beranda bila localStorage tidak tersedia.
        }
    };
    const onVisibilityChange = () => {
        if (document.visibilityState === "visible") void refresh();
    };
    onMounted(() => {
        void refresh();
        document.addEventListener("visibilitychange", onVisibilityChange);
    });
    onBeforeUnmount(() => {
        disposed = true;
        document.removeEventListener("visibilitychange", onVisibilityChange);
    });

    return { popup, dismiss, refresh, loading };
}
