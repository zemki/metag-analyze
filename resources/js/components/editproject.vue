<template>
  <div class="p-6 space-y-6 bg-white">
    <!-- Header -->
    <div class="pb-6 border-b border-gray-200">
      <div class="flex items-center justify-between">
        <div>
          <h3 class="text-2xl font-bold text-gray-900">{{ trans('Edit Project') }}</h3>
          <p class="mt-2 text-sm text-gray-600">{{ trans('You can edit your project details here.') }}</p>
        </div>
        <div v-if="isMartProject" class="flex items-center gap-3">
          <!-- Participants type this ID into the MART app to log in -->
          <span class="text-sm text-gray-600" :title="trans('Participants enter this ID in the MART app to log in.')">
            {{ trans('Project ID') }}
            <span data-test="project-id" class="font-mono font-semibold text-gray-900">{{ project.id }}</span>
          </span>
          <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
            <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
            </svg>
            {{ trans('MART Project') }}
          </span>
        </div>
      </div>
    </div>

    <!-- Editing Disabled Warning -->
    <div v-if="!editable" class="p-4 bg-yellow-50 border border-yellow-200 rounded-md">
      <div class="flex">
        <svg class="w-5 h-5 text-yellow-600 mr-3 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.996-.833-2.768 0L3.046 16.5c-.77.833.192 2.5 1.732 2.5z"/>
        </svg>
        <div>
          <h4 class="text-sm font-medium text-yellow-800 mb-1">{{ trans('Project Editing Disabled') }}</h4>
          <p class="text-sm text-yellow-700">
            {{ trans('This project cannot be edited because it has existing cases with data. To maintain data integrity and prevent inconsistencies, project structure is locked once cases are created.') }}
          </p>
        </div>
      </div>
    </div>

    <!-- Project Name -->
    <div class="space-y-2">
      <label for="name" class="block text-sm font-medium text-gray-700">{{ trans('Project Name') }} *</label>
      <input
          type="text"
          :disabled="!editable"
          id="name"
          v-model="projectData.name"
          class="block w-full px-4 py-3 rounded-md shadow-xs transition duration-150"
          :class="[
          editable
            ? 'border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200'
            : 'bg-gray-50 border-gray-200',
          {'border-red-500': projectData.name.trim() === '' && editable}
        ]"
          :placeholder="trans('Enter project name')"
      />
      <p v-if="projectData.name.trim() === '' && editable" class="text-sm text-red-600">
        {{ trans('Project name is required') }}
      </p>
    </div>

    <!-- Project Description -->
    <div class="space-y-2">
      <label for="description" class="block text-sm font-medium text-gray-700">{{ trans('Description') }} *</label>
      <textarea
          :disabled="!editable"
          id="description"
          v-model="projectData.description"
          rows="4"
          class="block w-full px-4 py-3 rounded-md shadow-xs transition duration-150"
          :class="[
          editable
            ? 'border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200'
            : 'bg-gray-50 border-gray-200',
          {'border-red-500': projectData.description.trim() === '' && editable}
        ]"
          :placeholder="trans('Enter project description')"
      ></textarea>
      <p v-if="projectData.description.trim() === '' && editable" class="text-sm text-red-600">
        {{ trans('Project description is required') }}
      </p>
    </div>

    <!-- Entity Name Field -->
    <div class="space-y-2" v-if="!isLegacyProject && !isMartProject">
      <label for="entityName" class="block text-sm font-medium text-gray-700">{{ trans('Entity Field Name') }}</label>
      <input
          type="text"
          :disabled="!editable"
          id="entityName"
          v-model="projectData.entityName"
          class="block w-full px-4 py-3 rounded-md shadow-xs transition duration-150"
          :class="editable ? 'border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200' : 'bg-gray-50 border-gray-200'"
          :placeholder="trans('Enter name for entity field (default: \'entity\')')"
      />
      <p class="text-xs text-gray-500">{{ trans('This name will be used in the mobile app. Default is \'entity\' if left empty.') }}</p>
    </div>

    <!-- Entity/Media Section -->
    <div class="space-y-4" v-if="!isMartProject">
      <div class="flex items-center justify-between">
        <div class="flex items-center">
          <label class="block text-sm font-medium text-gray-700">{{ isLegacyProject ? trans('Media') : (projectData.entityName || trans('Entity')) }}</label>
          <div class="ml-4 flex items-center" v-if="!isLegacyProject">
            <input
                type="checkbox"
                id="useEntity"
                v-model="projectData.useEntity"
                :disabled="!editable"
                class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
            />
            <label for="useEntity" class="ml-2 block text-sm text-gray-700">
              {{ trans('Include this field in the project') }}
            </label>
          </div>
        </div>
      </div>

      <!-- Show media input section ONLY if useEntity is true OR if it's a legacy project -->
      <div v-if="projectData.useEntity || isLegacyProject" class="space-y-3">
        <!-- Entity/Media Inputs -->
        <div v-for="(media, index) in projectData.media" :key="index"
             class="flex items-center space-x-2">
          <input
              type="text"
              v-model="projectData.media[index]"
              :disabled="!editable"
              class="flex-1 px-4 py-3 rounded-md shadow-xs transition duration-150"
              :class="editable ? 'border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200' : 'bg-gray-50 border-gray-200'"
              :placeholder="isLegacyProject ? trans('Enter media') : `${trans('Enter')} ${projectData.entityName || trans('entity')}`"
          />
          <button
              v-if="editable && projectData.media.length > 1"
              @click="removeMedia(index)"
              class="p-2 text-red-500 hover:bg-red-50 rounded-full transition-colors duration-150"
              :aria-label="isLegacyProject ? trans('Remove Media') : `${trans('Remove')} ${projectData.entityName || trans('Entity')}`"
          >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
          </button>
        </div>

        <!-- Add Button -->
        <button
            v-if="editable"
            @click="addMedia"
            class="inline-flex items-center px-4 py-2 text-sm font-medium text-blue-500 bg-blue-50 rounded-md hover:bg-blue-100 transition-colors duration-150"
        >
          <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 4v16m8-8H4"/>
          </svg>
          {{ isLegacyProject ? trans('Add Media') : `${trans('Add')} ${projectData.entityName || trans('Entity')}` }}
        </button>
      </div>
      <!-- Text below is shown when the entity field is disabled -->
      <p v-else-if="!isLegacyProject" class="text-xs text-gray-500">
        {{ trans('This field won\'t be included in the mobile app.') }}
      </p>
    </div>

    <!-- MART Project Sections -->
    <div v-if="isMartProject" class="space-y-6">
      <!-- Project Password: participants enter it in the app after the project ID -->
      <div class="pt-8 space-y-2">
        <label for="mart-project-password" class="block text-lg font-medium text-gray-900">{{ trans('Project password') }} *</label>
        <p class="text-sm text-gray-600">{{ trans('Participants enter it in the app after the project ID. It is case-sensitive.') }}</p>
        <input
            type="text"
            id="mart-project-password"
            v-model="projectData.projectPassword"
            :disabled="!editable"
            autocomplete="off"
            maxlength="255"
            class="mt-1 block w-full px-3 py-2 text-sm rounded-md shadow-xs focus:border-green-500 focus:ring focus:ring-green-200"
            :class="projectData.projectPassword.trim() ? 'border-gray-300' : 'border-red-500'"
        />
      </div>

      <!-- Project Availability Window (optional outer dates for the whole study) -->
      <div class="pt-8 space-y-6">
        <div class="pb-4 border-b border-gray-200">
          <h3 class="text-lg font-medium text-gray-900">{{ trans('Project Availability Window') }}</h3>
          <p class="mt-2 text-sm text-gray-600">
            {{ trans('Optional outer window for the whole study. If a start is not set, the project is available right away. If an end is not set, it remains available indefinitely. Day-to-day questionnaire timing is configured per questionnaire.') }}
          </p>
        </div>

        <div class="bg-gray-50 border border-gray-200 rounded-lg p-4 space-y-4">
          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-sm font-medium text-gray-700">{{ trans('Start date (optional)') }}</label>
              <input
                  type="date"
                  v-model="projectData.projectStartDate"
                  :disabled="!editable"
                  class="mt-1 block w-full px-3 py-2 text-sm rounded-md border-gray-300 shadow-xs focus:border-green-500 focus:ring focus:ring-green-200"
              />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700">{{ trans('Start time') }}</label>
              <input
                  type="time"
                  v-model="projectData.projectStartTime"
                  :disabled="!editable || !projectData.projectStartDate"
                  class="mt-1 block w-full px-3 py-2 text-sm rounded-md border-gray-300 shadow-xs focus:border-green-500 focus:ring focus:ring-green-200"
              />
              <p class="text-xs text-gray-400 mt-1">{{ trans('Defaults to 00:00 if a start date is set') }}</p>
            </div>
          </div>

          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-sm font-medium text-gray-700">{{ trans('End date (optional)') }}</label>
              <input
                  type="date"
                  v-model="projectData.projectEndDate"
                  :disabled="!editable"
                  class="mt-1 block w-full px-3 py-2 text-sm rounded-md border-gray-300 shadow-xs focus:border-green-500 focus:ring focus:ring-green-200"
              />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700">{{ trans('End time') }}</label>
              <input
                  type="time"
                  v-model="projectData.projectEndTime"
                  :disabled="!editable || !projectData.projectEndDate"
                  class="mt-1 block w-full px-3 py-2 text-sm rounded-md border-gray-300 shadow-xs focus:border-green-500 focus:ring focus:ring-green-200"
              />
              <p class="text-xs text-gray-400 mt-1">{{ trans('Defaults to 23:59 if an end date is set') }}</p>
            </div>
          </div>
        </div>
      </div>

      <!-- Data Collection Settings Section -->
      <div class="pt-8 space-y-6">
        <div class="pb-4 border-b border-gray-200">
          <h3 class="text-lg font-medium text-gray-900">{{ trans('Data Collection Settings') }}</h3>
          <p class="mt-2 text-sm text-gray-600">
            {{ trans('Configure automatic data collection for this project.') }}
          </p>
        </div>

        <!-- Collect Device Infos Toggle -->
        <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
          <div class="flex items-start">
            <div class="flex items-center h-5">
              <input
                  type="checkbox"
                  id="collect-device-infos"
                  v-model="projectData.collectDeviceInfos"
                  :disabled="!editable"
                  class="h-4 w-4 text-green-600 focus:ring-green-500 border-gray-300 rounded"
              />
            </div>
            <div class="ml-3">
              <label for="collect-device-infos" class="text-sm font-medium text-gray-900">
                {{ trans('Collect Device Infos') }}
              </label>
              <p class="text-xs text-gray-500">
                {{ trans('The app sends the phone\'s operating system, its version, model and manufacturer.') }}
              </p>
            </div>
          </div>
        </div>

        <!-- Collect Android Stats Toggle -->
        <div class="bg-gray-50 border border-gray-200 rounded-lg p-4 space-y-4">
          <div class="flex items-start">
            <div class="flex items-center h-5">
              <input
                  type="checkbox"
                  id="collect-android-stats"
                  v-model="projectData.collectAndroidStats"
                  :disabled="!editable"
                  class="h-4 w-4 text-green-600 focus:ring-green-500 border-gray-300 rounded"
              />
            </div>
            <div class="ml-3">
              <label for="collect-android-stats" class="text-sm font-medium text-gray-900">
                {{ trans('Collect Android Stats') }}
              </label>
              <p class="text-xs text-gray-500">
                {{ trans('Enable automatic collection of Android event log data in the background.') }}
              </p>
            </div>
          </div>

          <!-- Additional settings shown when collectAndroidStats is enabled -->
          <div v-if="projectData.collectAndroidStats" class="ml-7 pt-3 border-t border-gray-200 space-y-3">
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-medium text-gray-700">{{ trans('Initial hours to collect') }}</label>
                <input
                    type="number"
                    v-model.number="projectData.initialHoursOfAndroidStats"
                    :disabled="!editable"
                    min="1"
                    max="168"
                    class="mt-1 block w-full px-3 py-2 text-sm rounded-md border-gray-300 shadow-xs focus:border-green-500 focus:ring focus:ring-green-200"
                />
                <p class="text-xs text-gray-400 mt-1">{{ trans('Hours of historical data on first collection') }}</p>
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-700">{{ trans('Overlap hours') }}</label>
                <input
                    type="number"
                    v-model.number="projectData.overlapAndroidStatsHours"
                    :disabled="!editable"
                    min="0"
                    max="24"
                    class="mt-1 block w-full px-3 py-2 text-sm rounded-md border-gray-300 shadow-xs focus:border-green-500 focus:ring focus:ring-green-200"
                />
                <p class="text-xs text-gray-400 mt-1">{{ trans('Overlap to ensure no data is missed') }}</p>
              </div>
              <div>
                <label for="min-break-android-stats" class="block text-xs font-medium text-gray-700">{{ trans('Minimum break between Android stats collections (hours)') }}</label>
                <input
                    type="number"
                    id="min-break-android-stats"
                    v-model.number="projectData.minBreakBetweenAndroidStats"
                    :disabled="!editable"
                    min="0"
                    step="any"
                    class="mt-1 block w-full px-3 py-2 text-sm rounded-md border-gray-300 shadow-xs focus:border-green-500 focus:ring focus:ring-green-200"
                />
                <p class="text-xs text-gray-400 mt-1">{{ trans('Collection runs after each questionnaire submit. Leave empty for no break.') }}</p>
              </div>
            </div>
          </div>
        </div>

        <!-- Collect Data Donations Toggle -->
        <div class="bg-gray-50 border border-gray-200 rounded-lg p-4 space-y-4">
          <div class="flex items-start">
            <div class="flex items-center h-5">
              <input
                  type="checkbox"
                  id="collect-data-donations"
                  v-model="projectData.collectDataDonations"
                  :disabled="!editable"
                  class="h-4 w-4 text-green-600 focus:ring-green-500 border-gray-300 rounded"
              />
            </div>
            <div class="ml-3">
              <label for="collect-data-donations" class="text-sm font-medium text-gray-900">
                {{ trans('Collect data donations') }}
              </label>
              <p class="text-xs text-gray-500">
                {{ trans('Lets single questionnaires be marked as data donation questionnaires.') }}
              </p>
            </div>
          </div>

          <!-- Minimum break between data donation questionnaires -->
          <div v-if="projectData.collectDataDonations" class="ml-7 pt-3 border-t border-gray-200">
            <label for="min-break-data-donation" class="block text-xs font-medium text-gray-700">{{ trans('Minimum break between data donation questionnaires (hours)') }}</label>
            <input
                type="number"
                id="min-break-data-donation"
                v-model.number="projectData.minBreakBetweenDataDonationQuestionnaires"
                :disabled="!editable"
                min="0"
                step="any"
                class="mt-1 block w-48 px-3 py-2 text-sm rounded-md border-gray-300 shadow-xs focus:border-green-500 focus:ring focus:ring-green-200"
            />
            <p class="text-xs text-gray-400 mt-1">{{ trans('How long a participant waits after a data donation before the next one. Only matters when the project has a data donation questionnaire. Leave empty for no break.') }}</p>
          </div>
        </div>
      </div>

      <!-- MART Pages Section -->
      <div class="pt-8 space-y-6">
        <div class="pb-6 border-b border-gray-200">
          <h3 class="text-lg font-medium text-gray-900">{{ trans('Instruction Pages') }}</h3>
          <p class="mt-2 text-sm text-gray-600">{{ trans('Manage instruction pages with HTML content shown in the mobile app.') }}</p>
        </div>

        <!-- Pages List -->
        <div class="space-y-4">
          <h4 class="text-md font-medium text-gray-900">{{ trans('Pages') }}</h4>

          <!-- Page Items -->
          <div v-if="projectData.pages.length === 0" class="text-center py-8 text-gray-500">
            {{ trans('No pages added yet. Click "Add Page" to get started.') }}
          </div>

          <div v-for="(page, index) in projectData.pages" :key="index" class="border border-gray-300 rounded-lg p-4 space-y-4">
            <!-- Page Header -->
            <div class="flex justify-between items-start">
              <span class="text-sm font-medium text-gray-700">{{ trans('Page') }} {{ index + 1 }}</span>
              <button
                  v-if="editable"
                  type="button"
                  @click="removeMartPage(index)"
                  class="text-red-600 hover:text-red-900"
              >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                </svg>
              </button>
            </div>

            <!-- Page Name -->
            <div>
              <label class="block text-sm font-medium text-gray-700">{{ trans('Page Name') }} *</label>
              <input
                  type="text"
                  v-model="page.name"
                  :disabled="!editable"
                  class="mt-1 block w-full px-4 py-3 rounded-md shadow-xs transition duration-150"
                  :class="[
                  editable
                    ? 'border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200'
                    : 'bg-gray-100 border-gray-200',
                  {'border-red-500': page.name?.trim() === '' && editable}
                ]"
                  :placeholder="trans('Enter page name')"
              />
            </div>

            <!-- Page Content -->
            <div>
              <label class="block text-sm font-medium text-gray-700">{{ trans('Page Content (HTML)') }} *</label>
              <textarea
                  v-model="page.content"
                  :disabled="!editable"
                  rows="6"
                  class="mt-1 block w-full px-4 py-3 rounded-md shadow-xs transition duration-150"
                  :class="[
                  editable
                    ? 'border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200'
                    : 'bg-gray-100 border-gray-200',
                  {'border-red-500': page.content?.trim() === '' && editable}
                ]"
                  :placeholder="trans('Enter HTML content for the page')"
              ></textarea>
              <p class="text-xs text-gray-500 mt-1">{{ trans('You can use HTML tags for formatting (e.g., &lt;h1&gt;, &lt;p&gt;, &lt;strong&gt;, &lt;br&gt;, etc.)') }}</p>
            </div>

            <!-- Button Text -->
            <div>
              <label class="block text-sm font-medium text-gray-700">{{ trans('Button Text') }} *</label>
              <input
                  type="text"
                  v-model="page.buttonText"
                  :disabled="!editable"
                  class="mt-1 block w-full px-4 py-3 rounded-md shadow-xs transition duration-150"
                  :class="[
                  editable
                    ? 'border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200'
                    : 'bg-gray-100 border-gray-200',
                  {'border-red-500': page.buttonText?.trim() === '' && editable}
                ]"
                  :placeholder="trans('Continue')"
              />
            </div>

            <!-- Show on First App Start -->
            <div class="flex items-center">
              <input
                  type="checkbox"
                  :id="'page-first-start-' + index"
                  v-model="page.showOnFirstAppStart"
                  :disabled="!editable"
                  class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
              />
              <label :for="'page-first-start-' + index" class="ml-2 block text-sm text-gray-700">
                {{ trans('Show this page on first app start') }}
              </label>
            </div>

            <!-- Show in App Menu -->
            <div class="flex items-center">
              <input
                  type="checkbox"
                  :id="'page-show-in-menu-' + index"
                  v-model="page.showInMenu"
                  :disabled="!editable"
                  class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
              />
              <label :for="'page-show-in-menu-' + index" class="ml-2 block text-sm text-gray-700">
                {{ trans('Show in app menu') }}
              </label>
            </div>

            <!-- Page Type (Special Purpose) -->
            <div class="pt-3 border-t border-gray-200">
              <label class="block text-sm font-medium text-gray-700 mb-2">{{ trans('Special Page Purpose') }}</label>
              <p class="text-xs text-gray-500 mb-2">{{ trans('Assign a special purpose to this page. Only one page per type allowed.') }}</p>
              <div class="space-y-2">
                <div class="flex items-center">
                  <input
                      type="radio"
                      :id="'page-type-none-' + index"
                      :name="'page-type-' + index"
                      value=""
                      v-model="page.pageType"
                      :disabled="!editable"
                      class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300"
                  />
                  <label :for="'page-type-none-' + index" class="ml-2 text-sm text-gray-700">
                    {{ trans('Regular Page') }}
                  </label>
                </div>
                <div class="flex items-center">
                  <input
                      type="radio"
                      :id="'page-type-success-' + index"
                      :name="'page-type-' + index"
                      value="success"
                      v-model="page.pageType"
                      :disabled="!editable || hasPageType('success', index)"
                      class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300"
                  />
                  <label :for="'page-type-success-' + index" class="ml-2 text-sm" :class="pageTypeLabelClass('success', index)">
                    {{ trans('Success Page') }}
                    <span class="text-xs text-gray-400">{{ trans('(shown after questionnaire completion)') }}</span>
                  </label>
                </div>
                <div class="flex items-center">
                  <input
                      type="radio"
                      :id="'page-type-android-stats-' + index"
                      :name="'page-type-' + index"
                      value="android_stats_permission"
                      v-model="page.pageType"
                      :disabled="!editable || hasPageType('android_stats_permission', index)"
                      class="h-4 w-4 text-green-600 focus:ring-green-500 border-gray-300"
                  />
                  <label :for="'page-type-android-stats-' + index" class="ml-2 text-sm" :class="pageTypeLabelClass('android_stats_permission', index)">
                    {{ trans('Android Stats Permission') }}
                    <span class="text-xs text-gray-400">{{ trans('(instructions for log data access)') }}</span>
                  </label>
                </div>
                <div class="flex items-center">
                  <input
                      type="radio"
                      :id="'page-type-android-notif-' + index"
                      :name="'page-type-' + index"
                      value="android_notification_permission"
                      v-model="page.pageType"
                      :disabled="!editable || hasPageType('android_notification_permission', index)"
                      class="h-4 w-4 text-orange-600 focus:ring-orange-500 border-gray-300"
                  />
                  <label :for="'page-type-android-notif-' + index" class="ml-2 text-sm" :class="pageTypeLabelClass('android_notification_permission', index)">
                    {{ trans('Android Notification Permission') }}
                  </label>
                </div>
                <div class="flex items-center">
                  <input
                      type="radio"
                      :id="'page-type-ios-notif-' + index"
                      :name="'page-type-' + index"
                      value="ios_notification_permission"
                      v-model="page.pageType"
                      :disabled="!editable || hasPageType('ios_notification_permission', index)"
                      class="h-4 w-4 text-purple-600 focus:ring-purple-500 border-gray-300"
                  />
                  <label :for="'page-type-ios-notif-' + index" class="ml-2 text-sm" :class="pageTypeLabelClass('ios_notification_permission', index)">
                    {{ trans('iOS Notification Permission') }}
                  </label>
                </div>
              </div>
            </div>
          </div>

          <!-- Below the last page, like "Add Item" in the questionnaire editor -->
          <button
              v-if="editable"
              type="button"
              data-test="add-page"
              @click="addMartPage"
              class="w-full inline-flex justify-center items-center px-4 py-3 border-2 border-dashed border-gray-300 text-sm font-medium rounded-lg text-gray-600 bg-gray-50 hover:bg-blue-50 hover:border-blue-300 hover:text-blue-600 transition-colors"
          >
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
            </svg>
            {{ trans('Add Page') }}
          </button>
        </div>
      </div>
    </div>

    <!-- Standard Inputs Section -->
    <div v-else class="space-y-4">
      <div class="flex items-center justify-between">
        <label class="block text-sm font-medium text-gray-700">{{ trans('Number of Inputs') }} (0-3)</label>
        <div class="flex items-center space-x-2 bg-gray-100 rounded-lg p-1">
          <button
              :disabled="!editable || projectData.inputs.length <= 0"
              @click="decrementInputs"
              class="w-8 h-8 flex items-center justify-center rounded-md transition-colors duration-150"
              :class="editable && projectData.inputs.length > 0
              ? 'bg-blue-500 text-white hover:bg-blue-600'
              : 'bg-gray-200 text-gray-400'"
          >
            &minus;
          </button>
          <span class="w-8 text-center font-medium">{{ projectData.inputs.length }}</span>
          <button
              :disabled="!editable || projectData.inputs.length >= 3"
              @click="incrementInputs"
              class="w-8 h-8 flex items-center justify-center rounded-md transition-colors duration-150"
              :class="editable && projectData.inputs.length < 3
              ? 'bg-blue-500 text-white hover:bg-blue-600'
              : 'bg-gray-200 text-gray-400'"
          >
            &plus;
          </button>
        </div>
      </div>

      <!-- Standard Dynamic Inputs -->
      <div v-for="(input, index) in projectData.inputs" :key="index"
           class="p-6 border border-gray-200 rounded-lg space-y-4 bg-gray-50">
        <div class="space-y-4">
          <div>
            <label class="block text-sm font-medium text-gray-700">{{ trans('Input Name') }} *</label>
            <input
                type="text"
                v-model="input.name"
                :disabled="!editable"
                class="mt-1 block w-full px-4 py-3 rounded-md shadow-xs transition duration-150"
                :class="[
                editable
                  ? 'border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200'
                  : 'bg-gray-100 border-gray-200',
                {'border-red-500': input.name.trim() === '' && editable}
              ]"
                :placeholder="trans('Enter input name')"
            />
          </div>
          <div class="flex items-center">
            <input
                type="checkbox"
                :id="'mandatory-' + index"
                v-model="input.mandatory"
                :disabled="!editable"
                class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
            />
            <label :for="'mandatory-' + index" class="ml-2 block text-sm text-gray-700">
              {{ trans('Required field for users') }}
            </label>
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700">{{ trans('Type') }} *</label>
            <select
                v-model="input.type"
                :disabled="!editable"
                class="mt-1 block w-full px-4 py-3 rounded-md shadow-xs transition duration-150"
                :class="[
                editable
                  ? 'border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200'
                  : 'bg-gray-100 border-gray-200',
                {'border-red-500': input.type.trim() === '' && editable}
              ]"
            >
              <option disabled value="">{{ trans('Select Type') }}</option>
              <option v-for="type in config.available" :key="type" :value="type">{{ trans(type) }}</option>
            </select>
          </div>

          <!-- Answers for choice types -->
          <div v-if="isChoiceType(input.type)" class="space-y-3">
            <label class="block text-sm font-medium text-gray-700">{{ trans('Answers') }}</label>
            <div v-for="(answer, aIndex) in input.answers" :key="aIndex"
                 class="flex items-center space-x-2">
              <input
                  type="text"
                  v-model="input.answers[aIndex]"
                  @keyup="handleAdditionalInputs(index, aIndex, answer)"
                  :disabled="!editable"
                  class="flex-1 px-4 py-3 rounded-md shadow-xs transition duration-150"
                  :class="editable ? 'border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200' : 'bg-gray-100 border-gray-200'"
                  :placeholder="trans('Enter answer')"
              />
              <button
                  v-if="editable && input.answers.length > 1"
                  @click="removeAnswer(index, aIndex)"
                  class="p-2 text-red-500 hover:bg-red-50 rounded-full transition-colors duration-150"
              >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
              </button>
            </div>
            <button
                v-if="editable"
                @click="addAnswer(index)"
                class="inline-flex items-center px-4 py-2 text-sm font-medium text-blue-500 bg-blue-50 rounded-md hover:bg-blue-100 transition-colors duration-150"
            >
              <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 4v16m8-8H4"/>
              </svg>
              {{ trans('Add Answer') }}
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Error Message Display -->
    <div v-if="response" class="p-4 bg-red-50 border border-red-200 rounded-md">
      <div class="flex">
        <div class="flex-shrink-0">
          <svg class="h-5 w-5 text-red-400" fill="currentColor" viewBox="0 0 20 20">
            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd" />
          </svg>
        </div>
        <div class="ml-3">
          <p class="text-sm text-red-800">{{ response }}</p>
        </div>
        <div class="ml-auto pl-3">
          <div class="-mx-1.5 -my-1.5">
            <button @click="response = ''" class="inline-flex bg-red-50 rounded-md p-1.5 text-red-500 hover:bg-red-100">
              <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
              </svg>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Action Buttons (Optional) -->
    <div v-if="showButtons" class="flex items-center justify-end space-x-4 pt-6 border-t border-gray-200">
      <button
          @click="toggleEditMode"
          class="px-6 py-2 text-sm font-medium text-gray-700 bg-gray-100 rounded-md hover:bg-gray-200 transition-colors duration-150"
      >
        {{ editable ? trans('Cancel') : trans('Edit Project') }}
      </button>
      <button
          v-if="editable"
          @click="save(false)"
          :disabled="isLoading || !editable"
          class="inline-flex items-center px-6 py-2 text-sm font-medium text-white bg-blue-500 rounded-md hover:bg-blue-600 disabled:opacity-50 disabled:cursor-not-allowed transition-colors duration-150"
      >
        <svg v-if="isLoading" class="w-5 h-5 mr-2 animate-spin" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
          <path class="opacity-75" fill="currentColor"
                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        {{ trans('Save') }}
      </button>
      <button
          v-if="editable"
          @click="save(true)"
          :disabled="isLoading || !editable"
          class="inline-flex items-center px-6 py-2 text-sm font-medium text-white bg-green-600 rounded-md hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors duration-150"
      >
        <svg v-if="isLoading" class="w-5 h-5 mr-2 animate-spin" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
          <path class="opacity-75" fill="currentColor"
                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        {{ trans('Save and Close') }}
      </button>
    </div>

  </div>
</template>

<script>
import { emitter } from '../emitter.js';

export default {
  name: 'EditProject',

  components: {},

  props: {
    editable: {
      type: Boolean,
      default: false
    },
    project: {
      type: Object,
      required: true
    },
    config: {
      type: Object,
      required: true
    },
    projectmedia: {
      type: Array,
      default: () => []
    },
    showButtons: {
      type: Boolean,
      default: true
    }
  },

  emits: ['update:editable', 'project-updated'],

  data() {
    return {
      isLoading: false,
      response: "",
      isLegacyProject: false,
      cutoffDate: '2025-03-21', // Default cutoff date if not available from config
      projectData: {
        name: "",
        description: "",
        entityName: "entity",
        useEntity: true,
        inputs: [],
        media: [],
        questionnaireName: "",
        pages: [],
        // MART device infos; the API sends true for a project that never set it
        collectDeviceInfos: true,
        // MART Android Stats settings
        collectAndroidStats: false,
        initialHoursOfAndroidStats: 24,
        overlapAndroidStatsHours: 2,
        // MART minimum breaks in hours; empty = no break, the key is left out
        minBreakBetweenAndroidStats: '',
        minBreakBetweenDataDonationQuestionnaires: '',
        // MART "Collect data donations": web editor only, never sent to the app
        collectDataDonations: false,
        // Whether the project saved that setting; if not, it defaults from
        // the break and the questionnaires
        collectDataDonationsSaved: false,
        // MART Project Availability Window (both optional;
        // empty start = available right away, empty end = available indefinitely)
        projectStartDate: '',
        projectStartTime: '',
        projectEndDate: '',
        projectEndTime: '',
        // MART project password, entered in the app after the project ID
        projectPassword: '',
      },
    };
  },

  computed: {
    isMartProject() {
      try {
        const inputsData = JSON.parse(this.project.inputs || '[]');
        return Array.isArray(inputsData) && 
          inputsData.length > 0 && 
          inputsData[0].type === 'mart';
      } catch (error) {
        return false;
      }
    }
  },

  watch: {
    project: {
      immediate: true,
      handler() {
        this.initializeProjectData();
      },
    },
    // A time without its date is locked and never saved, so it goes too.
    'projectData.projectStartDate': function(date) {
      if (!date) this.projectData.projectStartTime = '';
    },
    'projectData.projectEndDate': function(date) {
      if (!date) this.projectData.projectEndTime = '';
    },
    'projectData.useEntity': function(newVal) {
      // When useEntity changes, update media array accordingly
      if (!this.isLegacyProject) {
        if (newVal === false) {
          // Clear media when useEntity is set to false
          this.projectData.media = [];
        } else if (this.projectData.media.length === 0) {
          // Initialize with one empty input when useEntity is set to true
          this.projectData.media = [''];
        }
      }
    }
  },

  methods: {
    // Questionnaires live in their own overlay; only their data donation
    // flags matter here, for the default below.
    async loadQuestionnaires() {
      try {
        const response = await window.axios.get(`/projects/${this.project.id}/questionnaires`);
        this.onQuestionnairesLoaded(response.data?.questionnaires || []);
      } catch (error) {
        // Without them the setting keeps its saved or break-based value.
      }
    },

    // A project that never saved "Collect data donations" has it on when it
    // has a data donation questionnaire.
    onQuestionnairesLoaded(schedules) {
      if (this.projectData.collectDataDonationsSaved) return;
      if (schedules.some(schedule => schedule.is_ios_data_donation || schedule.is_android_data_donation)) {
        this.projectData.collectDataDonations = true;
      }
    },

    trans(key) {
      // Translation helper
      if (typeof window.trans === 'undefined' || typeof window.trans[key] === 'undefined') {
        return key;
      } else {
        if (window.trans[key] === "") return key;
        return window.trans[key];
      }
    },

    initializeProjectData() {
      // Check if it's a legacy project (created before cutoff date)
      if (this.project.created_at) {
        const projectDate = new Date(this.project.created_at);
        const cutoffDate = new Date(this.cutoffDate);
        this.isLegacyProject = projectDate < cutoffDate;
      }

      // Basic project info
      this.projectData.name = this.project.name || '';
      this.projectData.description = this.project.description || '';
      this.projectData.entityName = this.project.entity_name || (this.isLegacyProject ? 'media' : 'entity');

      // Handle use_entity - convert database value (1/0) to boolean
      if (this.isLegacyProject) {
        this.projectData.useEntity = true; // Legacy projects always use entity
      } else {
        // For new projects, convert database value (1/0/true/false/null) to boolean
        const useEntityValue = this.project.use_entity;
        if (useEntityValue === null || useEntityValue === undefined) {
          this.projectData.useEntity = true; // Default to true for null/undefined
        } else {
          // Convert 1/0 or true/false to boolean
          this.projectData.useEntity = Boolean(Number(useEntityValue));
        }
      }

      // Initialize inputs
      try {
        const inputsData = JSON.parse(this.project.inputs || '[]');
        
        // Check if this is a MART project
        const isMartProject = Array.isArray(inputsData) && 
          inputsData.length > 0 && 
          inputsData[0].type === 'mart';
          
        if (isMartProject) {
          // For MART projects, extract config and questions
          const martConfig = inputsData.find(input => input.type === 'mart');
          const martQuestions = inputsData.filter(input => input.type !== 'mart');
          
          // Extract questionnaire name from MART config
          this.projectData.questionnaireName = martConfig?.questionnaireName || '';

          // Extract pages from MART config (ensure each page has pageType)
          this.projectData.pages = (martConfig?.projectOptions?.pages || []).map(page => ({
            ...page,
            pageType: page.pageType || ''
          }));

          this.projectData.collectDeviceInfos = martConfig?.projectOptions?.collectDeviceInfos ?? true;

          // Extract Android Stats settings from MART config
          this.projectData.collectAndroidStats = martConfig?.projectOptions?.collectAndroidStats ?? false;
          this.projectData.initialHoursOfAndroidStats = martConfig?.projectOptions?.initialHoursOfAndroidStats ?? 24;
          this.projectData.overlapAndroidStatsHours = martConfig?.projectOptions?.overlapAndroidStatsHours ?? 2;
          this.projectData.minBreakBetweenAndroidStats = martConfig?.projectOptions?.minBreakBetweenAndroidStats ?? '';
          this.projectData.minBreakBetweenDataDonationQuestionnaires = martConfig?.projectOptions?.minBreakBetweenDataDonationQuestionnaires ?? '';
          // Unsaved, it is on for a project with a data donation break; a data
          // donation questionnaire turns it on too, in onQuestionnairesLoaded.
          const savedCollectDataDonations = martConfig?.projectOptions?.collectDataDonations;
          this.projectData.collectDataDonationsSaved = typeof savedCollectDataDonations === 'boolean';
          this.projectData.collectDataDonations = this.projectData.collectDataDonationsSaved
            ? savedCollectDataDonations
            : this.projectData.minBreakBetweenDataDonationQuestionnaires !== '';
          if (!this.projectData.collectDataDonations && !this.projectData.collectDataDonationsSaved && this.project.id) {
            this.loadQuestionnaires();
          }

          // Extract Project Availability Window (both optional)
          this.projectData.projectStartDate = martConfig?.projectOptions?.startDateAndTime?.date ?? '';
          this.projectData.projectStartTime = martConfig?.projectOptions?.startDateAndTime?.time ?? '';
          this.projectData.projectEndDate = martConfig?.projectOptions?.endDateAndTime?.date ?? '';
          this.projectData.projectEndTime = martConfig?.projectOptions?.endDateAndTime?.time ?? '';
          this.projectData.projectPassword = martConfig?.projectOptions?.projectPassword ?? '';

          this.projectData.inputs = martQuestions.map(input => {
            const inputObj = {
              name: input.name || '',
              type: this.mapMetagTypeToMartType(input.type) || input.martMetadata?.originalType || input.type || '',
              mandatory: input.mandatory !== undefined ? input.mandatory : true,
            };
            

            // Handle MART-specific properties based on the MART type
            const martType = inputObj.type;
            
            if (martType === 'range') {
              inputObj.minValue = input.martMetadata?.minValue || input.minValue || 0;
              inputObj.maxValue = input.martMetadata?.maxValue || input.maxValue || 10;
              inputObj.steps = input.martMetadata?.steps || input.steps || 1;
            }
            
            if (martType === 'radio' || martType === 'checkbox') {
              // For MART choice types, convert from legacy answers to options structure
              if (Array.isArray(input.answers) && input.answers.length > 0) {
                inputObj.options = input.answers.map((answer, idx) => ({ text: answer, value: idx }));
              } else {
                inputObj.options = [{ text: '', value: 0 }];
              }
            } else if (this.isChoiceType(input.type)) {
              // For legacy MetaG choice types, keep answers structure
              inputObj.answers = Array.isArray(input.answers) && input.answers.some(a => a.trim() !== '')
                ? input.answers.filter(a => a.trim() !== '')
                : [''];
            } else {
              // For non-choice types, initialize an empty array
              inputObj.answers = [];
            }

            return inputObj;
          });
        } else {
          // For standard projects, process all inputs as before
          this.projectData.inputs = Array.isArray(inputsData) ? inputsData.map(input => {
            const inputObj = {
              name: input.name || '',
              type: input.type || '',
              mandatory: input.mandatory !== undefined ? input.mandatory : true,
            };

            // Handle answers based on input type
            if (this.isChoiceType(input.type)) {
              // For choice types, ensure we have at least one empty answer if none exist
              inputObj.answers = Array.isArray(input.answers) && input.answers.some(a => a.trim() !== '')
                ? input.answers.filter(a => a.trim() !== '')
                : [''];
            } else {
              // For non-choice types, initialize an empty array
              inputObj.answers = [];
            }

            return inputObj;
          }) : [];
        }
      } catch (error) {
        console.error('Error parsing inputs:', error);
        this.projectData.inputs = [];
      }

      // Initialize media based on useEntity
      if (this.isLegacyProject || this.projectData.useEntity) {
        // Only include media if useEntity is true or it's a legacy project
        this.projectData.media = Array.isArray(this.projectmedia) && this.projectmedia.length > 0 ?
            [...this.projectmedia] :
            [''];  // Start with one empty media input
      } else {
        // Clear media when useEntity is false
        this.projectData.media = [];
      }
    },

    // Input Management
    incrementInputs() {
      if (this.projectData.inputs.length < 3) {
        this.projectData.inputs.push({
          name: "",
          type: "",
          mandatory: true,
          answers: [""] // Initialize with empty answer for all input types
        });
      }
    },

    decrementInputs() {
      if (this.projectData.inputs.length > 0) {
        this.projectData.inputs.pop();
      }
    },

    addMedia() {
      const lastMedia = this.projectData.media[this.projectData.media.length - 1];
      if (lastMedia.trim() !== '') {
        this.projectData.media.push('');
      } else {
        this.showSnackbarMessage(this.trans('Please fill out the last media field before adding a new one.'));
      }
    },

    handleMediaInputs(index, media) {
      if (media.trim() === '' && index !== this.projectData.media.length - 1) {
        this.projectData.media.splice(index, 1);
      }
    },

    removeMedia(index) {
      if (this.projectData.media.length > 1) {
        this.projectData.media.splice(index, 1);
      }
    },

    // Answer Management
    handleAdditionalInputs(questionIndex, answerIndex, answer) {
      const answers = this.projectData.inputs[questionIndex].answers;
      const isLast = answerIndex === answers.length - 1;
      const isEmpty = answer.trim() === "";

      if (isLast && !isEmpty) {
        answers.push("");
      } else if (!isLast && isEmpty) {
        answers.splice(answerIndex, 1);
      }
    },

    addAnswer(index) {
      const answers = this.projectData.inputs[index].answers;
      const lastAnswer = answers[answers.length - 1];

      if (lastAnswer.trim() !== '') {
        answers.push("");
      } else {
        this.showSnackbarMessage(this.trans('Please fill out the last answer before adding a new one.'));
      }
    },

    removeAnswer(questionIndex, answerIndex) {
      const answers = this.projectData.inputs[questionIndex].answers;
      if (answers.length > 1) {
        answers.splice(answerIndex, 1);
      }
    },

    // MART Page Management Methods
    addMartPage() {
      this.projectData.pages.push({
        name: '',
        content: '',
        buttonText: 'Continue',
        showOnFirstAppStart: false,
        showInMenu: false,
        pageType: ''
      });
    },

    removeMartPage(index) {
      this.projectData.pages.splice(index, 1);
    },

    // Check if a page type is already used by another page
    hasPageType(type, currentIndex) {
      return this.projectData.pages.some((page, index) =>
        index !== currentIndex && page.pageType === type
      );
    },

    // A type another page holds is greyed out, label included
    pageTypeLabelClass(type, currentIndex) {
      return this.hasPageType(type, currentIndex) ? 'text-gray-400 cursor-not-allowed' : 'text-gray-700';
    },

    // Utility Methods
    isChoiceType(type) {
      return ['multiple choice', 'one choice'].includes(type);
    },

    isMartChoiceType(type) {
      return ['radio', 'checkbox'].includes(type);
    },

    // Map MetaG types back to MART types for editing
    mapMetagTypeToMartType(metagType) {
      const reverseMapping = {
        'text': 'text',
        'scale': 'range', // Default scale to range, but martMetadata.originalType takes precedence
        'one choice': 'radio',
        'multiple choice': 'checkbox'
      };
      
      return reverseMapping[metagType] || 'text';
    },

    // Map MART types to MetaG types for saving (same as createproject.vue)
    mapMartTypeToMetagType(martType) {
      const mapping = {
        'text': 'text',
        'textarea': 'text',
        'number': 'scale',
        'range': 'scale',
        'radio': 'one choice',
        'checkbox': 'multiple choice'
      };
      
      return mapping[martType] || 'text';
    },

    showSnackbarMessage(message) {
      emitter.emit('show-snackbar', message);
    },

    // Edit Mode Management
    toggleEditMode() {
      if (this.editable) {
        this.initializeProjectData();
        this.response = "";
      }
      this.$emit('update:editable', !this.editable);
    },

    // Save Project
    validateProjectData() {
      if (!this.projectData.name.trim()) return false;
      if (!this.projectData.description.trim()) return false;

      // MART project specific validation
      if (this.isMartProject) {
        if (!this.projectData.projectPassword.trim()) return false;

        for (const input of this.projectData.inputs) {
          if (!input.name.trim() || !input.type) return false;

          // Validate MART choice types
          if (this.isMartChoiceType(input.type)) {
            if (!Array.isArray(input.options) || input.options.length < 2) {
              return false;
            }
            if (!input.options.every(opt => opt.text && opt.text.trim() !== '')) {
              return false;
            }
          }
          
          // Validate range type
          if (input.type === 'range') {
            if (input.minValue >= input.maxValue) return false;
          }
        }
        
        // Validate pages
        for (const page of this.projectData.pages) {
          if (!page.name?.trim() || !page.content?.trim() || !page.buttonText?.trim()) {
            return false;
          }
        }
      } else {
        // Standard project validation
        for (const input of this.projectData.inputs) {
          if (!input.name.trim() || !input.type) return false;

          // For choice types, validate that there's at least one non-empty answer
          if (this.isChoiceType(input.type)) {
            // Make sure answers is an array
            if (!Array.isArray(input.answers)) {
              input.answers = [''];
              return false;
            }

            // Make sure there's at least one non-empty answer
            if (!input.answers.some(a => a && a.trim() !== '')) {
              return false;
            }
          } else {
            // For non-choice types, ensure answers is an empty array
            if (!Array.isArray(input.answers)) {
              input.answers = [];
            }
          }
        }
      }

      return true;
    },

    async save(closeAfterSave = false) {
      if (!this.validateProjectData()) {
        this.showSnackbarMessage(this.trans('Please fill in all required fields.'));
        return;
      }

      this.isLoading = true;

      try {
        const submitData = {
          id: this.project.id,
          name: this.projectData.name.trim(),
          description: this.projectData.description.trim()
        };

        // Always include entityName and useEntity for compatibility
        submitData.entityName = this.projectData.entityName?.trim() || 'entity';
        submitData.useEntity = this.projectData.useEntity;

        // Handle inputs differently for MART vs standard projects
        const originalInputsData = JSON.parse(this.project.inputs || '[]');
        const isMartProject = Array.isArray(originalInputsData) && 
          originalInputsData.length > 0 && 
          originalInputsData[0].type === 'mart';

        if (isMartProject) {
          // For MART projects, preserve the MART config and update only the questions
          const martConfig = originalInputsData.find(input => input.type === 'mart');
          
          // Update questionnaire name and pages in MART config
          if (martConfig) {
            martConfig.questionnaireName = this.projectData.questionnaireName;
            
            // Update pages in projectOptions
            if (!martConfig.projectOptions) {
              martConfig.projectOptions = {};
            }
            martConfig.projectOptions.pages = this.projectData.pages.map((page, index) => ({
              id: page.id || null, // Include ID for existing pages
              name: page.name,
              content: page.content,
              showOnFirstAppStart: page.showOnFirstAppStart,
              showInMenu: page.showInMenu,
              buttonText: page.buttonText,
              pageType: page.pageType || null,
              sortOrder: index
            }));

            martConfig.projectOptions.projectPassword = this.projectData.projectPassword.trim();
            martConfig.projectOptions.collectDeviceInfos = this.projectData.collectDeviceInfos;

            // Save Android Stats settings
            martConfig.projectOptions.collectAndroidStats = this.projectData.collectAndroidStats;
            martConfig.projectOptions.initialHoursOfAndroidStats = this.projectData.initialHoursOfAndroidStats;
            martConfig.projectOptions.overlapAndroidStatsHours = this.projectData.overlapAndroidStatsHours;

            // The web editor's own setting; ProjectOptionsResource leaves it out.
            martConfig.projectOptions.collectDataDonations = this.projectData.collectDataDonations;

            // Save the minimum breaks. The app applies a break only when its
            // key is present, so an empty field deletes the key. 0 is kept.
            // A negative or non-numeric value is deleted too: the API would
            // leave it out, so keeping it would show a break never applied.
            // The empty check comes first because Number('') is 0.
            for (const key of ['minBreakBetweenAndroidStats', 'minBreakBetweenDataDonationQuestionnaires']) {
              const hours = this.projectData[key];
              const value = Number(hours);
              if (hours === '' || hours === null || hours === undefined || !Number.isFinite(value) || value < 0) {
                delete martConfig.projectOptions[key];
              } else {
                martConfig.projectOptions[key] = value;
              }
            }

            // Save Project Availability Window. If a date is empty we delete
            // the key entirely so the mobile sees "available right away" /
            // "available indefinitely" per Roland's spec.
            if (this.projectData.projectStartDate) {
              martConfig.projectOptions.startDateAndTime = {
                date: this.projectData.projectStartDate,
                time: this.projectData.projectStartTime || '00:00',
              };
            } else {
              delete martConfig.projectOptions.startDateAndTime;
            }
            if (this.projectData.projectEndDate) {
              martConfig.projectOptions.endDateAndTime = {
                date: this.projectData.projectEndDate,
                time: this.projectData.projectEndTime || '23:59',
              };
            } else {
              delete martConfig.projectOptions.endDateAndTime;
            }
          }
          
          const processedQuestions = this.projectData.inputs.map(input => {
            const processedInput = { ...input };

            // Convert MART type back to MetaG type for storage
            processedInput.type = this.mapMartTypeToMetagType(input.type);

            // Handle MART choice types with options
            if (this.isMartChoiceType(input.type) && Array.isArray(input.options)) {
              // Convert options back to answers array for MetaG compatibility
              processedInput.answers = input.options
                .filter(opt => opt.text && opt.text.trim() !== '')
                .map(opt => opt.text.trim());
              processedInput.numberofanswer = processedInput.answers.length;
              delete processedInput.options; // Remove MART options structure
            } else if (this.isChoiceType(processedInput.type) && Array.isArray(input.answers)) {
              // For legacy choice types, filter out empty answers
              processedInput.answers = input.answers.filter(a => a && a.trim() !== '');
            } else {
              // For non-choice types, ensure clean structure
              delete processedInput.answers;
              delete processedInput.options;
            }

            // Store MART metadata for future editing
            processedInput.martMetadata = {
              originalType: input.type,
              minValue: input.minValue,
              maxValue: input.maxValue,
              steps: input.steps
            };
            
            return processedInput;
          });
          
          // Reconstruct the full inputs array with MART config + questions
          submitData.inputs = JSON.stringify([martConfig, ...processedQuestions]);
        } else {
          // For standard projects, process normally
          submitData.inputs = this.projectData.inputs.map(input => {
            // Ensure each input has an answers array
            const processedInput = { ...input };

            // If it's a choice type, filter out empty answers
            if (this.isChoiceType(input.type) && Array.isArray(input.answers)) {
              processedInput.answers = input.answers.filter(a => a && a.trim() !== '');
            } else {
              // For non-choice types, initialize an empty array
              processedInput.answers = [];
            }
            return processedInput;
          });

          // Stringify inputs array
          submitData.inputs = JSON.stringify(submitData.inputs);
        }

        // Include media based on project type
        if (this.isLegacyProject || this.projectData.useEntity) {
          submitData.media = this.projectData.media.filter(media => media.trim() !== "");
        } else {
          // When useEntity is false, don't include media at all to prevent it from being processed
          submitData.media = [];
          // Also reset the media array in the local state
          this.projectData.media = [];
        }

        const response = await window.axios.patch(`/projects/${submitData.id}`, submitData);

        // Controller returns simple string response
        this.showSnackbarMessage(response.data);

        // Emit the updated project data to parent component
        const updatedProject = {
          ...this.project,
          name: this.projectData.name.trim(),
          description: this.projectData.description.trim(),
          entity_name: this.projectData.entityName?.trim() || 'entity',
          use_entity: this.projectData.useEntity !== false ? 1 : 0,
          inputs: submitData.inputs // Already stringified
        };

        this.$emit('project-updated', updatedProject);

        // Note: Redirect is handled by parent component (ProjectCasesView) when in modal
        // This allows the modal to control the flow

      } catch (error) {
        let errorMessage = this.trans('An error occurred while saving.');

        if (error.response?.data) {
          if (error.response.data.errors) {
            // Handle validation errors
            const errors = Object.values(error.response.data.errors).flat();
            errorMessage = errors.join(', ');
          } else if (error.response.data.message) {
            errorMessage = error.response.data.message;
          }
        }


        this.showSnackbarMessage(errorMessage);

      } finally {
        this.isLoading = false;
      }
    }
  }
};
</script>
