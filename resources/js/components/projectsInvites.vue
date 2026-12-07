<template>
  <section class="p-6 space-y-6" data-test="project-sharing">
    <p class="text-sm text-gray-600">
      {{ trans('People you invite can open this project, see its cases and answers, change its settings and download its data.') }}
    </p>

    <!-- Invite form: owner and admins only -->
    <form v-if="canManage" class="space-y-2" @submit.prevent="invite">
      <label for="invitee" class="block text-sm font-medium text-gray-700">{{ trans('Invite by email') }}</label>
      <div class="flex items-start gap-2">
        <input
          id="invitee"
          v-model="toInvite"
          type="email"
          autocomplete="off"
          :placeholder="trans('name@example.org')"
          :aria-invalid="!!error"
          aria-describedby="invitee-help"
          class="block w-full px-3 py-2 text-sm bg-white border border-gray-300 rounded-md shadow-xs placeholder-gray-400 focus:outline-hidden focus:ring-1 focus:ring-blue-600 focus:border-blue-600"
        />
        <button
          type="submit"
          :disabled="loading || !toInvite.trim()"
          class="px-4 py-2 text-sm font-medium text-white bg-blue-600 rounded-md shadow-xs whitespace-nowrap hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
        >
          {{ loading ? trans('Inviting...') : trans('Invite') }}
        </button>
      </div>
      <p v-if="error" class="text-sm text-red-600" role="alert">{{ error }}</p>
      <p v-else id="invitee-help" class="text-xs text-gray-500">
        {{ trans('Someone without an account gets an email to set a password. Someone with an account sees the project in their list right away.') }}
      </p>
    </form>

    <!-- People with access -->
    <div>
      <h3 class="text-sm font-medium text-gray-900">{{ trans('People with access') }}</h3>
      <ul role="list" class="mt-2 border border-gray-200 divide-y divide-gray-200 rounded-md">
        <li v-if="ownerEmail" class="flex items-center gap-3 px-4 py-3">
          <span class="flex items-center justify-center w-8 h-8 text-xs font-semibold text-white bg-gray-500 rounded-full" aria-hidden="true">{{ initials(ownerEmail) }}</span>
          <span class="flex-1 text-sm text-gray-900 truncate">{{ ownerEmail }}</span>
          <span class="text-xs font-medium text-gray-500">{{ trans('Owner') }}</span>
        </li>
        <li v-for="member in members" :key="member.id" class="flex items-center gap-3 px-4 py-3" data-test="project-member">
          <span class="flex items-center justify-center w-8 h-8 text-xs font-semibold text-white bg-blue-500 rounded-full" aria-hidden="true">{{ initials(member.email) }}</span>
          <span class="flex-1 text-sm text-gray-900 truncate">{{ member.email }}</span>
          <span v-if="member.pending"
                class="px-2 py-0.5 text-xs font-medium text-amber-800 bg-amber-100 rounded-full"
                :title="trans('Has not set a password yet')">{{ trans('Invitation pending') }}</span>
          <button v-if="canManage"
                  type="button"
                  class="text-sm font-medium text-red-600 hover:text-red-800 focus:outline-hidden focus:underline"
                  @click="memberToRemove = member">
            {{ trans('Remove') }}
          </button>
        </li>
        <li v-if="members.length === 0" class="px-4 py-3 text-sm text-gray-500">
          {{ trans('Nobody else has access yet.') }}
        </li>
      </ul>
    </div>

    <Modal v-if="memberToRemove"
           :visible="true"
           :title="trans('Remove access')"
           :confirm-text="trans('Remove')"
           :danger="true"
           @confirm="remove(memberToRemove)"
           @cancel="memberToRemove = null">
      <p class="text-sm text-gray-600">
        {{ trans(':email will no longer see this project. Their account stays.', { email: memberToRemove.email }) }}
      </p>
    </Modal>
  </section>
</template>

<script>
import Modal from './global/modal.vue';
import { emitter } from '../emitter.js';
import { trans } from '@/utils/trans';

export default {
  name: 'ProjectsInvites',
  components: { Modal },
  props: {
    invitedlist: { type: Array, required: true },
    canManage: { type: Boolean, default: false },
    ownerEmail: { type: String, default: '' },
    project: { type: [Number, String], required: true },
  },
  emits: ['update:invitedlist'],
  data() {
    return {
      members: [...this.invitedlist],
      toInvite: '',
      loading: false,
      error: '',
      memberToRemove: null,
    };
  },
  methods: {
    trans,
    initials(email) {
      return (email || '?').slice(0, 2).toUpperCase();
    },
    serverMessage(error, fallback) {
      const data = error.response && error.response.data;
      if (data && data.errors) {
        return Object.values(data.errors).flat()[0];
      }
      if (error.response && error.response.status === 429) {
        return this.trans('Too many invitations. Please wait a few minutes.');
      }
      return (data && data.message) || fallback;
    },
    invite() {
      const email = this.toInvite.trim();
      this.error = '';
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        this.error = this.trans('Invalid email format');
        return;
      }
      if (this.members.some(m => m.email.toLowerCase() === email.toLowerCase())) {
        this.error = this.trans('This person already has access.');
        return;
      }

      this.loading = true;
      window.axios.post('/projects/invite', { email, project: this.project })
        .then(({ data }) => {
          if (data.user && !this.members.some(m => m.id === data.user.id)) {
            this.members.push(data.user);
            this.$emit('update:invitedlist', [...this.members]);
          }
          this.toInvite = '';
          emitter.emit('show-snackbar', data.message);
        })
        .catch(error => {
          this.error = this.serverMessage(error, this.trans('There was an error during the request - refresh page and try again'));
        })
        .finally(() => {
          this.loading = false;
        });
    },
    remove(member) {
      this.memberToRemove = null;
      window.axios.post('/projects/invite/' + member.id, { email: member.email, project: this.project })
        .then(({ data }) => {
          this.members = this.members.filter(m => m.id !== member.id);
          this.$emit('update:invitedlist', [...this.members]);
          emitter.emit('show-snackbar', data.message);
        })
        .catch(error => {
          emitter.emit('show-snackbar', this.serverMessage(error, this.trans('There was an error during the request - refresh page and try again')));
        });
    },
  },
};
</script>
