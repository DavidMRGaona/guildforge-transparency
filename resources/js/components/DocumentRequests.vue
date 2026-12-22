<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import AnsweredItem from './AnsweredItem.vue';
import CountedField from './CountedField.vue';
import PortalSection from './PortalSection.vue';
import { codePoints } from '../utils/codePoints';
import type {
    DocumentRequest,
    DocumentRequestLimits,
    DocumentRequestStatus,
} from '../types/transparency';

/**
 * «Pedir documentación» (LO 1/2002, art. 14.2): the member asks the board for a document that is
 * not published and reads, below, only their own requests with their state and the board's written
 * answer. The portal sends no files.
 */
const props = defineProps<{
    requests: DocumentRequest[];
    /** Without them no request is taken now: only the ones already made are shown */
    limits?: DocumentRequestLimits;
    /** Where the request is sent (the module's named route, given by the server) */
    url?: string;
    updatedOn?: string;
}>();

const { t } = useI18n();

const taken = computed(() => props.limits !== undefined && props.url !== undefined);
const open = ref(false);
const documentField = ref<InstanceType<typeof CountedField> | null>(null);
const form = useForm({ document: '', purpose: '' });

const tones: Record<DocumentRequestStatus, 'waiting' | 'yes' | 'no'> = {
    pending: 'waiting',
    granted: 'yes',
    rejected: 'no',
};

const tooLong = computed(
    () =>
        codePoints(form.document) > (props.limits?.document ?? 0) ||
        codePoints(form.purpose) > (props.limits?.purpose ?? 0)
);

async function show(): Promise<void> {
    open.value = true;
    await nextTick();
    documentField.value?.focus();
}

function cancel(): void {
    form.reset();
    form.clearErrors();
    open.value = false;
}

function submit(): void {
    if (tooLong.value || props.url === undefined) {
        return;
    }

    form.post(props.url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            open.value = false;
        },
    });
}
</script>

<template>
    <PortalSection
        heading-id="transparency-requests-title"
        :title="t(taken ? 'transparency.requests.title' : 'transparency.requests.mineTitle')"
        :intro="t(taken ? 'transparency.requests.intro' : 'transparency.requests.closed')"
        :updated-on="updatedOn"
        data-testid="transparency-requests"
    >
        <template v-if="limits && url">
            <div v-if="!open" class="mt-4">
                <BaseButton data-testid="transparency-request-open" @click="show">
                    {{ t('transparency.requests.open') }}
                </BaseButton>
            </div>

            <form v-else class="mt-4 space-y-4" novalidate @submit.prevent="submit">
                <CountedField
                    id="request-document"
                    ref="documentField"
                    v-model="form.document"
                    name="document"
                    :label="t('transparency.requests.document')"
                    :limit="limits.document"
                    :error="form.errors.document"
                    :disabled="form.processing"
                />
                <CountedField
                    id="request-purpose"
                    v-model="form.purpose"
                    name="purpose"
                    :label="t('transparency.requests.purpose')"
                    :limit="limits.purpose"
                    :error="form.errors.purpose"
                    :disabled="form.processing"
                    multiline
                />

                <p class="text-sm text-base-muted">{{ t('transparency.requests.noFiles') }}</p>

                <div class="flex flex-wrap gap-3">
                    <BaseButton
                        type="submit"
                        :loading="form.processing"
                        :disabled="tooLong"
                        data-testid="transparency-request-send"
                    >
                        {{ t('transparency.requests.send') }}
                    </BaseButton>
                    <BaseButton variant="ghost" :disabled="form.processing" @click="cancel">
                        {{ t('transparency.form.cancel') }}
                    </BaseButton>
                </div>
            </form>
        </template>

        <div :class="taken ? 'mt-8' : 'mt-4'">
            <h3 v-if="taken" class="text-lg font-semibold text-base-primary">
                {{ t('transparency.requests.mine') }}
            </h3>
            <p
                v-if="requests.length === 0"
                class="mt-2 text-base text-base-muted"
                data-testid="transparency-requests-empty"
            >
                {{ t('transparency.requests.none') }}
            </p>
            <ul v-else class="mt-3 space-y-4">
                <AnsweredItem
                    v-for="request in requests"
                    :key="request.id"
                    :title="request.document"
                    :text="request.purpose"
                    :details="request.createdOn"
                    :status="t(`transparency.requests.statuses.${request.status}`)"
                    :tone="tones[request.status]"
                    :response="request.response"
                    testid="transparency-request"
                />
            </ul>
        </div>
    </PortalSection>
</template>
