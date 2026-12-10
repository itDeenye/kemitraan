import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import api from "@/shared/services/api";
import type { DashboardPopupResponse } from "@/shared/types/dashboard-popup";

export function useDashboardPopups(panel: "admin" | "member") {
    const response = ref<DashboardPopupResponse | null>(null);
    const dismissedIds = ref<string[]>([]);
    const seenIds = ref<string[]>([]);
    const loading = ref(false);
    let request = 0;
    let disposed = false;
    let seenContext: string | null = null;
    const storageKey = computed(() => response.value
        ? `dny:dashboard-popups:${panel}:${response.value.viewer_id}` : null);
    const popupKey = (id: string) => id.startsWith("monthly-points:") && response.value
        ? `monthly-points:${response.value.date}` : id;
    const popup = computed(() => loading.value ? null
        : response.value?.popups.find(item => !dismissedIds.value.includes(popupKey(item.id))) ?? null);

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
            const nextContext = `${next.viewer_id}:${next.date}`;
            const sessionIds = seenContext === nextContext ? [...seenIds.value, ...dismissedIds.value] : [];
            response.value = next;
            seenContext = nextContext;
            let savedIds: string[] = [];
            try {
                const saved = JSON.parse(localStorage.getItem(storageKey.value!) || "null");
                if (saved?.date === next.date && Array.isArray(saved.ids)) {
                    savedIds = saved.ids.filter((id: unknown) => typeof id === "string");
                }
            } catch {
                // Popup tetap bisa ditutup selama sesi ini ketika penyimpanan browser diblokir.
            }
            seenIds.value = [...new Set([...sessionIds, ...savedIds].map(popupKey))];
            dismissedIds.value = [...seenIds.value];
        } catch {
            if (!disposed && currentRequest === request) response.value = null;
        } finally {
            if (!disposed && currentRequest === request) loading.value = false;
        }
    };

    const persistSeen = () => {
        if (!response.value || !storageKey.value) return;
        try {
            localStorage.setItem(storageKey.value, JSON.stringify({
                date: response.value.date, ids: seenIds.value,
            }));
        } catch {
            // Jangan menghalangi beranda bila localStorage tidak tersedia.
        }
    };
    const markShown = () => {
        if (popup.value?.type !== "monthly_points") return;
        const key = popupKey(popup.value.id);
        if (seenIds.value.includes(key)) return;
        seenIds.value = [...seenIds.value, key];
        persistSeen();
    };
    const dismiss = () => {
        if (!popup.value || !response.value) return;
        const key = popupKey(popup.value.id);
        dismissedIds.value = [...new Set([...dismissedIds.value, key])];
        seenIds.value = [...new Set([...seenIds.value, key])];
        persistSeen();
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

    return { popup, dismiss, markShown, refresh, loading };
}
