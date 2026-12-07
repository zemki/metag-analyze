<template>
  <div>
    <!-- Leave Project Modal -->
    <Modal
        v-if="showLeaveProjectModal"
        :title="trans('Confirm Leave')"
        :visible="showLeaveProjectModal"
        @confirm="detachUser"
        @cancel="closeLeaveProjectModal"
    >
      <p>{{ trans("Are you sure you want to leave this study?") }}</p>
    </Modal>

    <!-- Duplicate Project Modal -->
    <Modal
        v-if="showDuplicateProjectModal"
        :title="trans('Confirm Duplicate')"
        :visible="showDuplicateProjectModal"
        @confirm="duplicatestudy"
        @cancel="closeDuplicateModal"
    >
      {{ trans('Do you want to duplicate the project :name ?', { name: duplicateProjectName }) }}
    </Modal>
    <!-- Delete Project Modal -->
    <Modal
        v-if="showDeleteProjectModal"
        :title="trans('Confirm Delete')"
        :visible="showDeleteProjectModal"
        :confirm-text="trans('Delete Project')"
        :danger="true"
        @confirm="deleteStudy"
        @cancel="closeDeleteProjectModal"
    >
      <p class="text-sm text-gray-600">
        {{ trans("You are about to delete the project") }}
      </p>
      <p class="mt-2 text-base font-semibold text-gray-900">{{ deleteProjectName }}</p>
      <p class="mt-2 text-sm text-gray-600">
        {{ trans("and all its content.") }}
      </p>
      <p class="mt-3 text-xs font-medium text-red-600">
        {{ trans("This action cannot be undone.") }}
      </p>
    </Modal>



    <div class="pb-4 pl-4 pr-6 sm:pl-6 lg:pl-8 xl:pl-6 xl:border-t-0">
      <div class="flex items-center justify-between">
        <div class="flex items-center">
          <h1 class="text-lg font-medium mr-4">{{ trans("Projects") }}</h1>
          <a :href="productionUrl+'/projects/new'" :title="trans('Create a new Project')">
            <button type="button"
                    class="inline-flex items-center px-4 py-2 text-sm font-medium text-white bg-blue-500 border border-transparent rounded-md shadow-xs hover:bg-blue-700 focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
              <svg class="w-5 h-5 mr-2 -ml-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                   fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd"
                      d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z"
                      clip-rule="evenodd"/>
              </svg>
              {{ trans('New Project') }}
            </button>
          </a>
        </div>
        <div class="flex items-center space-x-4">
          <div v-if="invitesExists" class="flex items-center">
            <input v-model="onlyInvitation" id="invites" aria-describedby="invites-description"
                   name="invites" type="checkbox"
                   class="w-4 h-4 text-blue-500 border-gray-300 rounded focus:ring-blue-500"/>
            <label for="invites" class="ml-2 text-sm font-medium text-gray-700">{{ trans('Only Invitations') }}</label>
          </div>
          <div class="w-64">
            <label for="search-studies" class="sr-only">{{ trans("Search Projects") }}</label>
            <div class="relative">
              <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                <svg class="w-5 h-5 text-gray-500" xmlns="http://www.w3.org/2000/svg"
                     viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                  <path fill-rule="evenodd"
                        d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z"
                        clip-rule="evenodd"/>
                </svg>
              </div>
              <input type="search" id="search-studies" name="search-projects" v-model="search"
                     autocomplete="off"
                     class="block w-full py-2 pl-10 pr-3 leading-5 text-gray-900 placeholder-gray-500 bg-white border border-gray-300 rounded-md focus:outline-hidden focus:ring-0 focus:border-blue-500 sm:text-sm"
                     :placeholder="trans('Search Projects')"/>
            </div>
          </div>
        </div>
      </div>
    </div>
    <ul role="list" class="relative divide-y divide-gray-200">
      <li
          class="relative py-6 pl-8 pr-6 hover:bg-gray-50 sm:pl-10 lg:pl-12 xl:pl-10"
          v-for="(Project, index) in filteredList"
          :key="index"
      >
        <div class="flex items-start justify-between space-x-6">
          <div class="min-w-0 flex-1 space-y-3">
            <div>
              <div class="flex items-center space-x-3">
                <h2 class="text-3xl font-semibold text-gray-900">
                  <span class="absolute inset-0" aria-hidden="true"></span>
                  {{ Project.name }}
                </h2>
                <span 
                  v-if="Project.is_mart_project"
                  class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-green-100 text-green-800"
                >
                  <svg class="-ml-0.5 mr-1.5 h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z" />
                  </svg>
                  {{ trans('MART Project') }}
                </span>
                <span 
                  v-else
                  class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-blue-100 text-blue-800"
                >
                  <svg class="-ml-0.5 mr-1.5 h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z" />
                  </svg>
                  {{ trans('Standard Project') }}
                </span>
              </div>
            </div>

            <div
                class="w-full mt-2 text-sm font-medium text-gray-500 break-words group-hover:text-gray-900"
            >
              {{ Project.description }}
            </div>

            <p class="mb-2 text-sm font-bold break-words whitespace-normal">
              {{ trans("Info:") }}
            </p>
            <div
                class="max-w-sm p-2 text-sm text-left text-gray-500 lex bg-zinc-100"
            >
              {{ Project.is_mart_project
                  ? trans('Participants: :count', { count: Project.casescount ?? '' })
                  : trans('Cases N°: :count', { count: Project.casescount ?? '' }) }}<br/>
              {{ trans('Overall Entries N°: :count', { count: Project.entries ?? '' }) }}
            </div>
            <!-- Who the owner shared the project with -->
            <div v-if="Project.authiscreator && Project.members && Project.members.length"
                 class="flex flex-wrap items-center gap-1.5 text-sm"
                 data-test="project-members">
              <span class="font-medium text-gray-700">{{ trans('Shared with:') }}</span>
              <span v-for="member in Project.members"
                    :key="member.id"
                    class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-medium bg-gray-100 text-gray-700"
                    :title="member.pending ? trans('Has not set a password yet') : ''">
                {{ member.email }}<span v-if="member.pending" class="ml-1 text-amber-700">({{ trans('pending') }})</span>
              </span>
            </div>
            <span
                v-if="!Project.authiscreator"
                class="inline-flex items-center px-2.5 py-0.5 rounded-md text-sm font-medium bg-blue-100 text-blue-700"
            >
              <svg
                  class="-ml-0.5 mr-1.5 h-2 w-2 text-blue-500"
                  fill="currentColor"
                  viewBox="0 0 8 8"
              >
                <circle cx="4" cy="4" r="3"/>
              </svg>
              {{ trans("Invited By :owner", { owner: Project.owner }) }}
            </span>
          </div>

          <div class="flex flex-col items-end space-y-3 flex-shrink-0 sm:flex z-40">
            <div class="space-y-2 w-full">
              <a
                  :title="trans('manage Project')"
                  :href="productionUrl + '/projects/' + Project.id"
                  class="block text-center w-full px-3 py-1.5 text-sm font-medium text-white bg-blue-500 border border-transparent rounded-md shadow-xs cursor-pointer hover:bg-blue-700 hover:text-indigo-200 focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
              >
                {{ trans("Manage Project") }}
              </a>

              <a
                  v-if="Project.authiscreator"
                  href="#"
                  @click="confirmDelete(Project.id, Project.name)"
                  class="block text-center w-full px-3 py-1.5 text-sm font-medium text-white bg-red-500 rounded-md shadow-xs hover:bg-red-300 focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-red-500"
              >{{ trans("Delete Project") }}</a
              >
              <a
                  v-if="Project.authiscreator"
                  href="#"
                  @click="confirmduplicate(Project.id, Project.name)"
                  class="block text-center w-full px-3 py-1.5 text-sm font-medium text-white bg-blue-500 rounded-md shadow-xs hover:bg-blue-700 hover:text-gray-200 focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
              >{{ trans("Duplicate Project") }}</a
              >
              <a
                  v-if="!Project.authiscreator"
                  href="#"
                  @click="confirmLeaveProject(loggedUser, Project.id)"
                  class="block text-center w-full px-3 py-1.5 text-sm font-medium text-white bg-red-500 rounded-md shadow-xs hover:bg-red-300 focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-red-500"
              >{{ trans("Leave Project") }}</a
              >
            </div>
          </div>
        </div>
      </li>
    </ul>
  </div>
</template>
<script>
import Modal from "./global/modal.vue";
import { emitter } from '../emitter.js';
import { trans } from '@/utils/trans';

export default {
  name: "ProjectsList",
  props: {
    projects: {
      type: String,
      required: true
    },
    user: {
      type: String,
      required: true
    }
  },
  components: {
    Modal,
  },
  inject: ['productionUrl'],
  computed: {
    filteredList() {
      return JSON.parse(this.projects).filter((project) => {
        if (this.onlyInvitation) {
          return (
              project.name.toLowerCase().includes(this.search.toLowerCase()) &&
              !project.authiscreator
          );
        } else {
          return project.name.toLowerCase().includes(this.search.toLowerCase());
        }
      });
    },
    invitesExists() {
      return this.filteredList.some((s) => !s.authiscreator);
    },
  },
  data() {
    return {
      search: "",
      loggedUser: JSON.parse(this.user),
      onlyInvitation: false,
      interviewee: "",
      leaveProjectStudyId: null,
      leaveProjectUserId: null,
      duplicateProjectId: null,
      duplicateProjectName: "",
      showDeleteProjectModal: false,
      deleteProjectId: null,
      deleteProjectName: "",
      showLeaveProjectModal: false,
      showDuplicateProjectModal: false,
      loading: false,
      message: ""
    };
  },
  mounted() {
  },
  methods: {
    trans,
    confirmLeaveProject(userToDetach, studyId) {
      this.leaveProjectStudyId = studyId;
      this.leaveProjectUserId = userToDetach.id;
      this.showLeaveProjectModal = true;
    },
    detachUser() {
      const self = this;
      window.axios
          .post(
              "/projects/invite/" + self.leaveProjectUserId,
              {
                email: self.loggedUser.email,
                project: self.leaveProjectStudyId,
              }
          )
          .then((response) => {
            self.showSnackbarMessage(response.data.message);
            setTimeout(() => {
              window.location.reload();
            }, 1000);
          })
          .catch((error) => {
            self.showSnackbarMessage(
                self.trans("There was an error during the request - refresh page and try again")
            );
          });
    },
    closeLeaveProjectModal() {
      this.showLeaveProjectModal = false;
      this.leaveProjectStudyId = null;
      this.leaveProjectUserId = null;
    },
    closeDuplicateModal() {
      this.showDuplicateProjectModal = false;
      this.duplicateProjectId = null;
      this.duplicateProjectName = "";
    },
    confirmduplicate(id, name) {
      this.duplicateProjectId = id;
      this.duplicateProjectName = name;
      this.showDuplicateProjectModal = true;
    },
    duplicatestudy() {
      this.loading = true;
      this.message = "";
      const self = this;

      window.axios
          .get("projects/" + self.duplicateProjectId + "/duplicate")
          .then((response) => {
            setTimeout(() => {
              self.loading = false;
              localStorage.setItem('snackbarMessage', self.trans("Project duplicated"));
              window.location.reload();
            }, 500);
          })
          .catch((error) => {
            console.error(error);
            self.loading = false;
            self.showSnackbarMessage(
                self.trans("There was an error during the request - refresh page and try again")
            );
          });
    },
    // Updated to use the event emitter instead of $refs or $root
    showSnackbarMessage(message) {
      // Always use the emitter for messaging
      emitter.emit('show-snackbar', message);
    },
    confirmDelete(id, name) {
      this.deleteProjectId = id;
      this.deleteProjectName = name;
      this.showDeleteProjectModal = true;
    },
    deleteStudy() {
      this.loading = true;
      this.message = "";
      const self = this;

      window.axios
          .delete('/projects/' + self.deleteProjectId, {data: self.deleteProjectId})
          .then((response) => {
            setTimeout(() => {
              self.loading = false;
              localStorage.setItem("snackbarMessage", self.trans("Project deleted"));
              window.location.reload();
            }, 500);
          })
          .catch((error) => {
            self.loading = false;
            self.showSnackbarMessage(error.response?.data || self.trans("Error deleting project"));
          });
    },
    closeDeleteProjectModal() {
      this.showDeleteProjectModal = false;
      this.deleteProjectId = null;
      this.deleteProjectName = "";
    },
  },
};
</script>
