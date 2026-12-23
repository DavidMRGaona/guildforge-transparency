<script setup lang="ts">
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import BoardForm from './BoardForm.vue';
import CountedField from './CountedField.vue';
import OwnList from './OwnList.vue';
import PortalSection from './PortalSection.vue';
import { formatCalendarDay } from '../utils/calendarDay';
import { codePoints } from '../utils/codePoints';
import { lastKnown } from '../utils/lastKnown';
import type {
    DocumentRequest,
    DocumentRequestLimits,
    DocumentRequestStatus,
    OwnListPage,
    SentItem,
} from '../types/transparency';

/**
 * «Preguntar a la junta» (LO 1/2002, arts. 14.2 and 21): the member asks the board for a document
 * that is not published or for information, and reads, below, only their own requests with their state
 * and the board's written answer. The portal sends no files. Nothing is drawn while they are not taken,
 * but for the ones already made and a form somebody is writing.
 */
const props = defineProps<{
    /** Missing, or with none, when the member never sent any */
    requests?: OwnListPage<DocumentRequest>;
    /** Without them no request is taken now: only the ones already made are shown */
    limits?: DocumentRequestLimits;
    /** Where the request is sent (the module's named route, given by the server) */
    url?: string;
    updatedOn?: string;
}>();

const { t, locale } = useI18n();

const taken = computed(() => props.limits !== undefined && props.url !== undefined);
const open = ref(false);
const kept = lastKnown(() => props.limits);
const form = useForm({ document: '', purpose: '' });

const tones: Record<DocumentRequestStatus, 'waiting' | 'yes' | 'no'> = {
    pending: 'waiting',
    granted: 'yes',
    rejected: 'no',
};

const tooLong = computed(
    () =>
        codePoints(form.document) > (kept.value?.document ?? 0) ||
        codePoints(form.purpose) > (kept.value?.purpose ?? 0)
);

const items = computed<SentItem[]>(() =>
    (props.requests?.items ?? []).map((request) => ({
        id: request.id,
        title: request.document,
        text: request.purpose,
        sent: t('transparency.lists.sentOn', {
            date: formatCalendarDay(request.createdOn, locale.value),
        }),
        answered:
            request.answeredOn === null
                ? null
                : t('transparency.lists.answeredOn', {
                      date: formatCalendarDay(request.answeredOn, locale.value),
                  }),
        status: t(`transparency.requests.statuses.${request.status}`),
        tone: tones[request.status],
        response: request.response,
    }))
);
</script>

<template>
    <PortalSection
        v-if="taken || open || items.length > 0"
        heading-id="transparency-requests-title"
        :title="
            t(taken || open ? 'transparency.requests.title' : 'transparency.requests.mineTitle')
        "
        :intro="!taken && !open ? t('transparency.requests.closed') : undefined"
        :updated-on="updatedOn"
        guide="transparency.site.request-documents"
        data-testid="transparency-requests"
    >
        <!-- The form, once open, takes the whole width under the text -->
        <div v-if="taken || open" :class="{ 'lg:flex lg:justify-between lg:gap-x-8': !open }">
            <p v-if="taken" class="mt-1 min-w-0 text-sm text-base-secondary">
                {{ t('transparency.requests.intro') }}
            </p>
            <BoardForm
                v-model:open="open"
                :form="form"
                :url="taken ? url : undefined"
                :too-long="tooLong"
                :open-label="t('transparency.requests.open')"
                :send-label="t('transparency.requests.send')"
                :refused-text="t('transparency.requests.refused')"
                button-beside
                testid="transparency-request"
            >
                <CountedField
                    id="request-document"
                    v-model="form.document"
                    name="document"
                    :label="t('transparency.requests.document')"
                    :hint="t('transparency.requests.documentHint')"
                    :limit="kept?.document ?? 0"
                    :error="form.errors.document"
                    :disabled="form.processing"
                />
                <CountedField
                    id="request-purpose"
                    v-model="form.purpose"
                    name="purpose"
                    :label="t('transparency.requests.purpose')"
                    :hint="t('transparency.requests.purposeHint')"
                    optional
                    :limit="kept?.purpose ?? 0"
                    :error="form.errors.purpose"
                    :disabled="form.processing"
                    multiline
                />

                <p class="text-sm text-base-muted">{{ t('transparency.requests.noFiles') }}</p>
            </BoardForm>
        </div>

        <div v-if="items.length > 0" :class="taken || open ? 'mt-8' : 'mt-4'">
            <h3 v-if="taken || open" class="text-lg font-semibold text-base-primary">
                {{ t('transparency.requests.mine') }}
            </h3>
            <OwnList
                class="mt-3"
                :items="items"
                :page="requests?.page ?? 1"
                :pages="requests?.pages ?? 1"
                prop="documentRequests"
                parameter="solicitudes"
                :pages-label="t('transparency.requests.pages')"
                :sending="form.processing"
                testid="transparency-request"
            />
        </div>
    </PortalSection>
</template>
