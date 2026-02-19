<script setup lang="ts">
import { Button } from '@/Components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card'
import { Input } from '@/Components/ui/input'
import { Label } from '@/Components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, router, useForm } from '@inertiajs/vue3'

defineProps<{
  types: { value: string, label: string }[]
}>()

const form = useForm({
  name: '',
  hostname: '',
  ip_address: '',
  type: 'web',
})

function submit() {
  form.post(route('servers.store'))
}
</script>

<template>
  <Head title="Add Server" />
  <AuthenticatedLayout>
    <template #header>
      <h2 class="text-xl font-semibold leading-tight text-gray-800">
        Add Server
      </h2>
    </template>

    <div class="py-12">
      <div class="mx-auto max-w-2xl sm:px-6 lg:px-8">
        <Card>
          <CardHeader>
            <CardTitle>New Server</CardTitle>
            <CardDescription>
              Add a server to start monitoring. You'll receive an API key and bootstrap command.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <form class="space-y-6" @submit.prevent="submit">
              <div class="space-y-2">
                <Label for="name">Server Name</Label>
                <Input
                  id="name"
                  v-model="form.name"
                  placeholder="api-1, db-primary, worker-1..."
                  required
                />
                <p v-if="form.errors.name" class="text-sm text-destructive">
                  {{ form.errors.name }}
                </p>
              </div>

              <div class="space-y-2">
                <Label for="hostname">Hostname</Label>
                <Input
                  id="hostname"
                  v-model="form.hostname"
                  placeholder="api-1.example.com"
                />
                <p v-if="form.errors.hostname" class="text-sm text-destructive">
                  {{ form.errors.hostname }}
                </p>
              </div>

              <div class="space-y-2">
                <Label for="ip_address">IP Address</Label>
                <Input
                  id="ip_address"
                  v-model="form.ip_address"
                  placeholder="10.0.0.1"
                />
                <p v-if="form.errors.ip_address" class="text-sm text-destructive">
                  {{ form.errors.ip_address }}
                </p>
              </div>

              <div class="space-y-2">
                <Label for="type">Server Type</Label>
                <Select v-model="form.type">
                  <SelectTrigger>
                    <SelectValue placeholder="Select a type" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem v-for="t in types" :key="t.value" :value="t.value">
                      {{ t.label }}
                    </SelectItem>
                  </SelectContent>
                </Select>
                <p v-if="form.errors.type" class="text-sm text-destructive">
                  {{ form.errors.type }}
                </p>
              </div>

              <div class="flex items-center gap-4">
                <Button type="submit" :disabled="form.processing">
                  Add Server
                </Button>
                <button
                  type="button"
                  class="text-sm text-muted-foreground hover:text-foreground"
                  @click="router.visit(route('servers.index'))"
                >
                  Cancel
                </button>
              </div>
            </form>
          </CardContent>
        </Card>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
