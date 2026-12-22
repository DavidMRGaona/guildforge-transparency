<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import { useNotifications } from '@/composables/useNotifications';

/** What it uses of Inertia's form helper */
interface SentForm {
    processing: boolean;
    reset: () => void;
    clearErrors: () => void;
    post: (
        url: string,
        options: {
            preserveScroll: boolean;
            onSuccess: (page: { props: object }) => void;
            onError: (errors: object) => void;
            onFinish: () => void;
        }
    ) => void;
}

/**
 * A form a member writes to the board with, behind a button; its fields go in the slot. It takes
 * the focus where the eyes go: to the first field when it opens, to the first one with an error, and
 * back to the button when it closes. If they stopped being taken while it was open, what was written
 * stays and it says why it was not sent. That it was sent is said here too: the layout only shows
 * warnings, and Inertia keeps equal props as they were, so nobody watching them would hear the same
 * words twice.
 */
const props = defineProps<{
    form: SentForm;
    /** Where it is sent; missing while the board takes none */
    url?: string;
    /** Some text is over its limit: it is not sent */
    tooLong: boolean;
    openLabel: string;
    sendLabel: string;
    /** Said when it cannot be sent because they are no longer taken */
    refusedText: string;
    /** The button goes at the right of what is before it from `lg` on, in a row its parent makes */
    buttonBeside?: boolean;
    /** Prefix of the test ids of its parts */
    testid: string;
}>();

const open = defineModel<boolean>('open', { required: true });

const { t } = useI18n();
const notifications = useNotifications();

const openButton = ref<InstanceType<typeof BaseButton> | null>(null);
const formElement = ref<HTMLFormElement | null>(null);
const refusal = ref<HTMLElement | null>(null);
/** The server answered `closed`: they were not being taken when it arrived */
const closed = ref(false);

function focusFirst(selector: string): void {
    formElement.value?.querySelector<HTMLElement>(selector)?.focus();
}

async function show(): Promise<void> {
    open.value = true;
    await nextTick();
    focusFirst('input, textarea');
}

function focusOpenButton(): void {
    const button: unknown = openButton.value?.$el;

    if (button instanceof HTMLElement) {
        button.focus();
    }
}

function close(): void {
    closed.value = false;
    props.form.reset();
    props.form.clearErrors();
    open.value = false;
}

async function cancel(): Promise<void> {
    close();
    await nextTick();
    focusOpenButton();
}

function submit(): void {
    if (props.url === undefined) {
        return;
    }

    if (props.tooLong) {
        focusFirst('[aria-invalid="true"]');

        return;
    }

    closed.value = false;
    props.form.post(props.url, {
        preserveScroll: true,
        onSuccess: (page) => {
            close();
            const { flash } = page.props as { flash?: { success?: string | null } };

            if (flash?.success) {
                notifications.success(flash.success);
            }
        },
        onError: (errors) => {
            closed.value = 'closed' in errors;
        },
        onFinish: finish,
    });
}

/** The focus waits for the page: until then the form is still there, its fields disabled */
async function finish(): Promise<void> {
    await nextTick();

    if (!open.value) {
        focusOpenButton();
    } else if (refusal.value) {
        refusal.value.focus();
    } else {
        focusFirst('[aria-invalid="true"]');
    }
}
</script>

<template>
    <div v-if="!open" :class="buttonBeside ? 'shrink-0 max-lg:mt-4 lg:mt-2' : 'mt-4'">
        <BaseButton ref="openButton" :data-testid="`${testid}-open`" @click="show">
            {{ openLabel }}
        </BaseButton>
    </div>

    <form v-else ref="formElement" class="mt-4 space-y-4" novalidate @submit.prevent="submit">
        <p
            v-if="closed || url === undefined"
            ref="refusal"
            role="alert"
            tabindex="-1"
            class="rounded-md bg-warning-bg p-3 text-base text-base-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
            :data-testid="`${testid}-refused`"
        >
            {{ refusedText }}
        </p>

        <slot />

        <div class="flex flex-wrap gap-3">
            <BaseButton
                v-if="url !== undefined"
                type="submit"
                :loading="form.processing"
                :disabled="tooLong"
                :data-testid="`${testid}-send`"
            >
                {{ sendLabel }}
            </BaseButton>
            <BaseButton
                variant="ghost"
                :disabled="form.processing"
                :data-testid="`${testid}-cancel`"
                @click="cancel"
            >
                {{
                    t(url === undefined ? 'transparency.form.discard' : 'transparency.form.cancel')
                }}
            </BaseButton>
        </div>
    </form>
</template>
