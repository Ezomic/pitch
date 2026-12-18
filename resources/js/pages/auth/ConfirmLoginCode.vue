<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import ConfirmLoginCodeController from '@/actions/App/Http/Controllers/Auth/ConfirmLoginCodeController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

defineOptions({
    layout: {
        title: 'Confirm it is you',
        description:
            'Changing security settings or deleting your account needs a fresh code from your inbox',
    },
});

defineProps<{
    email?: string;
    codeSent?: boolean;
}>();
</script>

<template>
    <Head title="Confirm it is you" />

    <Form
        v-if="!codeSent"
        v-bind="ConfirmLoginCodeController.send.form()"
        v-slot="{ processing }"
        class="flex flex-col gap-6"
    >
        <p class="text-center text-sm text-muted-foreground">
            We will email a 6-digit code to {{ email }}.
        </p>

        <Button
            type="submit"
            class="w-full"
            :disabled="processing"
            data-test="send-confirm-code"
        >
            <Spinner v-if="processing" />
            Email me a code
        </Button>
    </Form>

    <Form
        v-else
        v-bind="ConfirmLoginCodeController.store.form()"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-2">
            <Label for="code">Code</Label>
            <Input
                id="code"
                name="code"
                required
                autofocus
                inputmode="numeric"
                autocomplete="one-time-code"
                placeholder="123456"
            />
            <InputError :message="errors.code" />
            <p class="text-sm text-muted-foreground">
                We sent a 6-digit code to {{ email }}. It expires in 10 minutes.
            </p>
        </div>

        <Button
            type="submit"
            class="w-full"
            :disabled="processing"
            data-test="confirm-code"
        >
            <Spinner v-if="processing" />
            Confirm
        </Button>
    </Form>
</template>
