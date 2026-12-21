<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import { useNotifications } from '@/composables/useNotifications';
import PortalSection from './PortalSection.vue';
import type {
    DocumentRequest,
    DocumentRequestLimits,
    DocumentRequestStatus,
} from '../types/transparency';

/**
 * «Pedir documentación» (LO 1/2002, art. 14.2): the member asks the board for a document that is
 * not published and reads, below, only their own requests with their state and the board's written
 * answer. Everything is plain text, drawn as text (never HTML). The portal sends no files.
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
const documentField = ref<HTMLInputElement | null>(null);
const form = useForm({ document: '', purpose: '' });
const page = usePage<{ flash?: { success?: string } }>();
const notifications = useNotifications();

// The layout only shows warnings: the confirmation of a sent request is shown here
watch(
    () => page.props.flash?.success,
    (message) => {
        if (message) {
            notifications.success(message);
        }
    },
    { immediate: true }
);

const statusClasses: Record<DocumentRequestStatus, string> = {
    pending: 'bg-warning-bg text-base-primary',
    granted: 'bg-success-bg text-base-primary',
    rejected: 'bg-error-bg text-base-primary',
};

// Counted in code points, as the server counts (a native maxlength counts UTF-16 units)
const documentLeft = computed(() => (props.limits?.document ?? 0) - [...form.document].length);
const purposeLeft = computed(() => (props.limits?.purpose ?? 0) - [...form.purpose].length);
const tooLong = computed(() => documentLeft.value < 0 || purposeLeft.value < 0);

const purposeDescribedBy = computed(() =>
    form.errors.purpose ? 'request-purpose-count request-purpose-error' : 'request-purpose-count'
);
const documentDescribedBy = computed(() =>
    form.errors.document
        ? 'request-document-count request-document-error'
        : 'request-document-count'
);

async function show(): Promise<void> {
    open.value = true;
    await nextTick();
    documentField.value?.focus();
}

function countText(left: number): string {
    return left < 0
        ? t('transparency.requests.over', { count: -left }, -left)
        : t('transparency.requests.left', { count: left }, left);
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
        <template v-if="taken">
            <div v-if="!open" class="mt-4">
                <BaseButton data-testid="transparency-request-open" @click="show">
                    {{ t('transparency.requests.open') }}
                </BaseButton>
            </div>

            <form v-else class="mt-4 space-y-4" novalidate @submit.prevent="submit">
                <div>
                    <label
                        for="request-document"
                        class="block text-sm font-medium text-base-primary"
                    >
                        {{ t('transparency.requests.document') }}
                    </label>
                    <input
                        id="request-document"
                        ref="documentField"
                        v-model="form.document"
                        type="text"
                        name="document"
                        required
                        :disabled="form.processing"
                        :aria-invalid="!!form.errors.document"
                        :aria-describedby="documentDescribedBy"
                        class="mt-1 w-full rounded-md border border-default bg-surface px-4 py-2 text-base-primary shadow-sm transition-colors placeholder-base-muted focus:border-primary-500 focus:ring-2 focus:ring-primary-500 disabled:cursor-not-allowed disabled:bg-muted disabled:text-base-muted"
                        :class="{
                            'border-error focus:border-error focus:ring-error':
                                form.errors.document,
                        }"
                    />
                    <p
                        id="request-document-count"
                        class="mt-1 text-sm"
                        :class="documentLeft < 0 ? 'text-error' : 'text-base-muted'"
                    >
                        {{ countText(documentLeft) }}
                    </p>
                    <p
                        v-if="form.errors.document"
                        id="request-document-error"
                        class="mt-1 text-sm text-error"
                        role="alert"
                    >
                        {{ form.errors.document }}
                    </p>
                </div>

                <div>
                    <label
                        for="request-purpose"
                        class="block text-sm font-medium text-base-primary"
                    >
                        {{ t('transparency.requests.purpose') }}
                    </label>
                    <textarea
                        id="request-purpose"
                        v-model="form.purpose"
                        name="purpose"
                        required
                        rows="4"
                        :disabled="form.processing"
                        :aria-invalid="!!form.errors.purpose"
                        :aria-describedby="purposeDescribedBy"
                        class="mt-1 w-full resize-y rounded-md border border-default bg-surface px-4 py-2 text-base-primary shadow-sm transition-colors placeholder-base-muted focus:border-primary-500 focus:ring-2 focus:ring-primary-500 disabled:cursor-not-allowed disabled:bg-muted disabled:text-base-muted"
                        :class="{
                            'border-error focus:border-error focus:ring-error': form.errors.purpose,
                        }"
                    />
                    <p
                        id="request-purpose-count"
                        class="mt-1 text-sm"
                        :class="purposeLeft < 0 ? 'text-error' : 'text-base-muted'"
                    >
                        {{ countText(purposeLeft) }}
                    </p>
                    <p
                        v-if="form.errors.purpose"
                        id="request-purpose-error"
                        class="mt-1 text-sm text-error"
                        role="alert"
                    >
                        {{ form.errors.purpose }}
                    </p>
                </div>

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
                        {{ t('transparency.requests.cancel') }}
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
                <li
                    v-for="request in requests"
                    :key="request.id"
                    class="rounded-md border border-default p-4"
                    data-testid="transparency-request"
                >
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <p class="min-w-0 break-words font-medium text-base-primary">
                            {{ request.document }}
                        </p>
                        <span
                            class="rounded-full px-3 py-1 text-sm font-medium"
                            :class="statusClasses[request.status]"
                            data-testid="transparency-request-status"
                        >
                            {{ t(`transparency.requests.statuses.${request.status}`) }}
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-base-muted">{{ request.createdOn }}</p>
                    <p class="mt-2 whitespace-pre-line break-words text-base text-base-secondary">
                        {{ request.purpose }}
                    </p>
                    <div
                        v-if="request.response"
                        class="mt-3 rounded-md bg-muted p-3"
                        data-testid="transparency-request-response"
                    >
                        <p class="text-sm font-medium text-base-primary">
                            {{ t('transparency.requests.response') }}
                        </p>
                        <p
                            class="mt-1 whitespace-pre-line break-words text-base text-base-secondary"
                        >
                            {{ request.response }}
                        </p>
                    </div>
                </li>
            </ul>
        </div>
    </PortalSection>
</template>
