<script setup lang="ts">
import type { Server } from '@/types'
import HealthOverview from '@/Components/Dashboard/HealthOverview.vue'
import ServerCard from '@/Components/Server/ServerCard.vue'
import { Button } from '@/Components/ui/button'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link } from '@inertiajs/vue3'
import { Plus, ServerCrash } from 'lucide-vue-next'

defineProps<{
  servers: Server[]
}>()
</script>

<template>
  <Head title="Servers" />
  <AuthenticatedLayout>
    <template #header>
      <div class="flex items-center justify-between">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">
          Servers
        </h2>
        <Link :href="route('servers.create')">
          <Button>
            <Plus class="mr-2 h-4 w-4" />
            Add Server
          </Button>
        </Link>
      </div>
    </template>

    <div class="py-12">
      <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
        <HealthOverview v-if="servers.length > 0" :servers="servers" />

        <div v-if="servers.length > 0" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <ServerCard v-for="server in servers" :key="server.id" :server="server" />
        </div>

        <div v-else class="rounded-lg border border-dashed p-12 text-center">
          <ServerCrash class="mx-auto h-12 w-12 text-muted-foreground" />
          <h3 class="mt-4 text-lg font-medium">
            No servers yet
          </h3>
          <p class="mt-2 text-sm text-muted-foreground">
            Add your first server to start monitoring.
          </p>
          <Link :href="route('servers.create')" class="mt-4 inline-block">
            <Button>
              <Plus class="mr-2 h-4 w-4" />
              Add Server
            </Button>
          </Link>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
