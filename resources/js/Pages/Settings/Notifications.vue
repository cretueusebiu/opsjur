<script setup lang="ts">
import { Button } from '@/Components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card'
import { Input } from '@/Components/ui/input'
import { Label } from '@/Components/ui/label'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, useForm } from '@inertiajs/vue3'
import { Bell, Mail, MessageSquare } from 'lucide-vue-next'

const props = defineProps<{
  preferences: {
    email_enabled: boolean
    slack_webhook_url: string | null
  }
}>()

const form = useForm({
  email_enabled: props.preferences.email_enabled,
  slack_webhook_url: props.preferences.slack_webhook_url || '',
})

function submit() {
  form.patch(route('settings.notifications.update'))
}
</script>

<template>
  <Head title="Notification Settings" />

  <AuthenticatedLayout>
    <template #header>
      <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
        Notification Settings
      </h2>
    </template>

    <div class="py-12">
      <div class="mx-auto max-w-2xl sm:px-6 lg:px-8">
        <form @submit.prevent="submit">
          <!-- Email Notifications -->
          <Card>
            <CardHeader>
              <div class="flex items-center gap-2">
                <Mail class="h-5 w-5" />
                <div>
                  <CardTitle>Email Notifications</CardTitle>
                  <CardDescription>Receive alerts via email when analysis severity is warning or critical.</CardDescription>
                </div>
              </div>
            </CardHeader>
            <CardContent>
              <div class="flex items-center gap-3">
                <input
                  id="email_enabled"
                  v-model="form.email_enabled"
                  type="checkbox"
                  class="h-4 w-4 rounded border-gray-300 text-primary focus:ring-primary"
                >
                <Label for="email_enabled">Enable email notifications</Label>
              </div>
            </CardContent>
          </Card>

          <!-- Slack Notifications -->
          <Card class="mt-6">
            <CardHeader>
              <div class="flex items-center gap-2">
                <MessageSquare class="h-5 w-5" />
                <div>
                  <CardTitle>Slack Notifications</CardTitle>
                  <CardDescription>Receive alerts in your Slack channel. Leave empty to disable.</CardDescription>
                </div>
              </div>
            </CardHeader>
            <CardContent>
              <div class="space-y-2">
                <Label for="slack_webhook_url">Slack Webhook URL</Label>
                <Input
                  id="slack_webhook_url"
                  v-model="form.slack_webhook_url"
                  type="url"
                  placeholder="https://hooks.slack.com/services/..."
                />
                <p v-if="form.errors.slack_webhook_url" class="text-sm text-red-600">
                  {{ form.errors.slack_webhook_url }}
                </p>
              </div>
            </CardContent>
          </Card>

          <!-- Save -->
          <div class="mt-6 flex justify-end">
            <Button type="submit" :disabled="form.processing">
              <Bell class="mr-2 h-4 w-4" />
              Save Settings
            </Button>
          </div>
        </form>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
