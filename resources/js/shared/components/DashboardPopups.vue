<template>
    <v-dialog
        :model-value="!paused && popup !== null"
        max-width="520"
        scrollable
        aria-labelledby="dashboard-popup-title"
        @update:model-value="value => { if (!value) dismiss(); }"
    >
        <v-card v-if="popup" rounded="xl">
            <v-card-text class="pa-6">
                <div v-if="hasIllustration" class="popup-hero mb-4">
                    <BirthdayIllustration v-if="isBirthdayPopup" />
                    <MonthlyPointsIllustration v-else />
                    <v-btn class="popup-close" icon="mdi-close" variant="text" size="small" aria-label="Tutup pemberitahuan" @click="dismiss" />
                </div>
                <div v-else class="d-flex align-start justify-space-between ga-3 mb-4">
                    <v-avatar color="primary" variant="tonal" size="56" rounded="xl">
                        <v-icon :icon="popup.type === 'monthly_points' ? 'mdi-flag-checkered' : 'mdi-cake-variant-outline'" size="30" />
                    </v-avatar>
                    <v-btn icon="mdi-close" variant="text" size="small" aria-label="Tutup pemberitahuan" @click="dismiss" />
                </div>
                <h2 id="dashboard-popup-title" class="text-h6 font-weight-bold mb-3 popup-title" :class="{ 'text-center': hasIllustration }">{{ popup.title }}</h2>
                <p class="text-body-2 text-medium-emphasis popup-message" :class="{ 'text-center': hasIllustration }">{{ popup.message }}</p>

                <div v-if="popup.progress" class="mt-5">
                    <div class="d-flex justify-space-between text-body-2 mb-2">
                        <span>{{ popup.progress.label }}</span>
                        <strong>{{ popup.progress.total_points }} / {{ popup.progress.minimum_points }} poin</strong>
                    </div>
                    <v-progress-linear
                        :model-value="Math.min(100, popup.progress.total_points / popup.progress.minimum_points * 100)"
                        color="primary"
                        height="8"
                        rounded
                        aria-label="Pencapaian minimum poin bulanan"
                    />
                    <p class="text-caption text-medium-emphasis mt-2">Poin mengikuti data pembayaran yang telah disetujui.</p>
                </div>

                <ul v-if="popup.members" class="birthday-list mt-5">
                    <li v-for="member in popup.members" :key="member.id" class="birthday-member">
                        <div class="birthday-member-info">
                            <strong class="text-body-2">{{ member.name }}</strong>
                            <span class="text-caption text-medium-emphasis">{{ member.code }} · {{ member.level || "Mitra" }}</span>
                            <span class="text-caption text-medium-emphasis">{{ member.mobile_phone || "-" }}</span>
                        </div>
                        <v-btn
                            v-if="member.contact_url"
                            :href="member.contact_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            variant="tonal"
                            color="primary"
                            size="small"
                            prepend-icon="mdi-whatsapp"
                            class="text-none"
                        >Hubungi</v-btn>
                    </li>
                </ul>
            </v-card-text>
            <v-card-actions class="px-6 pb-6 pt-0 flex-wrap ga-2" :class="{ 'justify-center': hasIllustration }">
                <v-btn v-if="popup.action" :to="popup.action.to" color="primary" variant="flat" class="text-none" @click="dismiss">
                    {{ popup.action.label }}
                </v-btn>
                <v-btn :variant="popup.action ? 'text' : 'flat'" color="primary" class="text-none" @click="dismiss">
                    {{ popup.action ? "Nanti" : "Tutup" }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<script setup lang="ts">
import { computed, watch } from "vue";
import { useDashboardPopups } from "@/shared/composables/useDashboardPopups";
import BirthdayIllustration from "./BirthdayIllustration.vue";
import MonthlyPointsIllustration from "./MonthlyPointsIllustration.vue";

const props = withDefaults(defineProps<{
    panel: "admin" | "member";
    paused?: boolean;
}>(), { paused: false });
const { popup, dismiss, markShown } = useDashboardPopups(props.panel);
const isBirthdayPopup = computed(() => popup.value?.type === "birthday" || popup.value?.type === "birthdays");
const hasIllustration = computed(() => isBirthdayPopup.value || popup.value?.type === "monthly_points");

watch([popup, () => props.paused], ([activePopup, paused]) => {
    if (activePopup && !paused) markShown();
}, { flush: "post" });
</script>

<style scoped>
.popup-hero {
    position: relative;
    display: flex;
    justify-content: center;
    padding: 0 20px 8px;
}

.popup-close {
    position: absolute;
    top: -8px;
    right: -8px;
}

.popup-title {
    overflow-wrap: anywhere;
}

.popup-message {
    line-height: 1.7;
}

.birthday-list {
    list-style: none;
    padding: 0;
}

.birthday-member {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 0.875rem 0;
}

.birthday-member + .birthday-member {
    border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.birthday-member-info {
    display: grid;
    gap: 0.125rem;
    min-width: 0;
    overflow-wrap: anywhere;
}
</style>
