<template>
  <div class="fixed z-50 inset-0 overflow-y-auto" @click.self="close">
    <div class="flex items-center justify-center min-h-screen p-2 sm:p-4">
      <!-- Background overlay -->
      <div class="fixed inset-0 bg-gray-500/75 transition-opacity z-40"></div>

      <!-- Modal panel -->
      <div class="flex flex-col w-full sm:w-[80vw] max-w-none h-[94vh] bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all relative z-50">
        <!-- Header -->
        <div class="shrink-0 bg-white px-4 py-2 border-b border-gray-200">
          <div class="flex items-center justify-between">
            <h3 class="text-base leading-6 font-medium text-gray-900">
              {{ isEditMode ? trans('Edit Questionnaire') : trans('Add Questionnaire') }}
            </h3>
            <button
                @click="close"
                class="text-gray-400 hover:text-gray-500 focus:outline-hidden"
            >
              <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
              </svg>
            </button>
          </div>
        </div>

        <!-- Body -->
        <div class="flex-1 min-h-0 bg-white px-6 py-4 overflow-y-auto">
          <!-- Warning for edit mode -->
          <div v-if="isEditMode" class="mb-6 p-4 bg-yellow-50 border border-yellow-200 rounded-md">
            <div class="flex">
              <svg class="w-5 h-5 text-yellow-600 mr-3 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.996-.833-2.768 0L3.046 16.5c-.77.833.192 2.5 1.732 2.5z"/>
              </svg>
              <div>
                <h4 class="text-sm font-medium text-yellow-800 mb-1">{{ trans('Editing Mid-Study') }}</h4>
                <p class="text-sm text-yellow-700">
                  {{ trans('Editing items will increment the version number. Previous submissions are tracked with the old version for data analysis.') }}
                </p>
                <p class="text-sm text-yellow-700 mt-1">
                  {{ trans('Current version') }}: <strong>{{ schedule.questions_version || 1 }}</strong>
                </p>
              </div>
            </div>
          </div>

          <div class="space-y-6">
            <!-- Questionnaire Settings -->
            <div class="space-y-4">
              <!-- Questionnaire Name -->
              <div>
                <label class="block text-sm font-medium text-gray-700">{{ trans('Questionnaire Name') }} *</label>
                <input
                    v-model="formData.name"
                    :class="errorBorder('name')"
                    type="text"
                    class="mt-1 block w-full px-4 py-3 rounded-md shadow-xs border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200"
                    :placeholder="trans('e.g., Daily Check-in, Morning Questionnaire')"
                />
              </div>

              <!-- Questionnaire ID: what the app knows the questionnaire by -->
              <div>
                <label for="questionnaire-id-input" class="block text-sm font-medium text-gray-700">{{ trans('Questionnaire ID') }} *</label>
                <input
                    id="questionnaire-id-input"
                    v-model.number="formData.questionnaire_id"
                    :class="errorBorder('questionnaire_id')"
                    :disabled="questionnaireIdLocked"
                    type="number"
                    min="1"
                    :max="maxQuestionnaireId"
                    step="1"
                    class="mt-1 block w-40 px-4 py-2 rounded-md shadow-xs border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200 disabled:bg-gray-100 disabled:text-gray-500"
                />
                <p class="mt-1 text-xs text-gray-500">
                  {{ questionnaireIdLocked
                    ? trans('Participants have already logged in to this project, so its questionnaire IDs can\'t change: their phones file answers under them.')
                    : trans('Unique in the project. The app files answers under it.') }}
                </p>
              </div>

              <!-- Introductory Text -->
              <div>
                <label class="block text-sm font-medium text-gray-700">{{ trans('Introductory Text (optional)') }}</label>
                <textarea
                    v-model="formData.introductory_text"
                    rows="3"
                    class="mt-1 block w-full px-4 py-3 rounded-md shadow-xs border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200"
                    :placeholder="trans('Text to display at the top of this questionnaire')"
                ></textarea>
                <p class="mt-1 text-xs text-gray-500">{{ trans('This text will be shown at the top of the questionnaire before any items.') }}</p>
              </div>

              <!-- Questionnaire Type — hidden for data-donation questionnaires:
                   the app shows one after a regular questionnaire, never on a
                   schedule of its own. -->
              <div v-if="dataDonationType === 'none'">
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ trans('Questionnaire Type') }} *</label>
                <div class="grid grid-cols-2 gap-4">
                  <button
                      type="button"
                      @click="formData.type = 'single'"
                      :class="[
                        'p-4 border-2 rounded-lg text-left transition-all',
                        formData.type === 'single'
                          ? 'border-blue-500 bg-blue-50'
                          : 'border-gray-300 hover:border-gray-400'
                      ]"
                  >
                    <div class="font-medium text-gray-900">{{ trans('Single') }}</div>
                    <div class="text-xs text-gray-600 mt-1">{{ trans('One-time questionnaire') }}</div>
                  </button>
                  <button
                      type="button"
                      @click="setTypeRepeating"
                      :class="[
                        'p-4 border-2 rounded-lg text-left transition-all',
                        formData.type === 'repeating'
                          ? 'border-blue-500 bg-blue-50'
                          : 'border-gray-300 hover:border-gray-400'
                      ]"
                  >
                    <div class="font-medium text-gray-900">{{ trans('Repeating') }}</div>
                    <div class="text-xs text-gray-600 mt-1">{{ trans('Multiple times during study') }}</div>
                  </button>
                </div>
              </div>

              <!-- Show After Repeating Questionnaire - Only for single, non-donation questionnaires.
                   When checked, the login start and the start date are hidden. -->
              <div v-if="formData.type === 'single' && dataDonationType === 'none' && repeatingQuestionnaires.length > 0" class="space-y-3 p-4 bg-purple-50 rounded-lg border border-purple-200">
                <div class="flex items-center">
                  <input
                      v-model="formData.use_show_after_repeating"
                      type="checkbox"
                      id="use_show_after_repeating"
                      class="h-4 w-4 text-purple-600 focus:ring-purple-400 border-gray-300 rounded"
                  />
                  <label for="use_show_after_repeating" class="ml-2 block text-sm font-medium text-purple-900">
                    {{ trans('Show after completing a repeating questionnaire') }}
                  </label>
                </div>
                <p class="text-xs text-purple-700">
                  {{ trans('This single questionnaire will only appear after the participant has completed a minimum number of submissions from a repeating questionnaire.') }}
                </p>

                <div v-if="formData.use_show_after_repeating" class="ml-6 space-y-3">
                  <div>
                    <label class="block text-sm font-medium text-purple-800">{{ trans('Select Repeating Questionnaire') }}</label>
                    <select
                        v-model="formData.show_after_repeating_quest_id"
                        :class="errorBorder('show_after_repeating_quest_id')"
                        class="mt-1 block w-full px-3 py-2 border border-purple-300 rounded-md shadow-xs focus:ring-purple-500 focus:border-purple-500 bg-white"
                    >
                      <option :value="null" disabled>{{ trans('Select a questionnaire...') }}</option>
                      <option
                          v-for="q in repeatingQuestionnaires"
                          :key="q.questionnaire_id"
                          :value="q.questionnaire_id"
                      >
                        {{ q.name }} ({{ trans('ID') }}: {{ q.questionnaire_id }})
                      </option>
                    </select>
                  </div>

                  <div>
                    <label class="block text-sm font-medium text-purple-800">{{ trans('Minimum completions required') }}</label>
                    <input
                        v-model.number="formData.show_after_amount"
                        :class="errorBorder('show_after_amount')"
                        type="number"
                        min="1"
                        step="1"
                        class="mt-1 block w-full px-3 py-2 border border-purple-300 rounded-md shadow-xs focus:ring-purple-500 focus:border-purple-500"
                    />
                    <p v-if="!isWholeNumber(formData.show_after_amount)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                    <p class="mt-1 text-xs text-purple-600">
                      {{ trans('This questionnaire will appear after the participant completes at least this many submissions.') }}
                    </p>
                  </div>
                </div>
              </div>


              <!-- Date/Time Settings — hidden for data-donation questionnaires,
                   which the app never sends dates for, and for a single
                   questionnaire shown after a repeating one. -->
              <div v-if="dataDonationType === 'none' && !showsAfterRepeating" class="space-y-3">
                <div class="flex justify-between items-center">
                  <h4 class="text-sm font-medium text-gray-900">{{ trans('Schedule Dates') }}</h4>
                  <button
                      v-if="!formData.start_on_first_login"
                      type="button"
                      @click="useProjectDates"
                      class="inline-flex items-center px-3 py-1 text-xs font-medium rounded-md focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 text-blue-700 bg-blue-50 hover:bg-blue-100"
                  >
                    <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2" />
                    </svg>
                    {{ trans('Use Project Dates') }}
                  </button>
                </div>

                <!-- Start after login: hides the start date and time. -->
                <div class="p-3 bg-green-50 rounded-lg border border-green-200">
                  <div class="flex items-center">
                    <input
                        v-model="formData.start_on_first_login"
                        type="checkbox"
                        id="start_on_first_login"
                        class="h-4 w-4 text-green-600 focus:ring-green-400 border-gray-300 rounded"
                    />
                    <label for="start_on_first_login" class="ml-2 block text-sm text-green-900">
                      {{ trans('Start after participant logs in') }}
                    </label>
                  </div>
                  <div v-if="formData.start_on_first_login" class="mt-3 ml-6">
                    <div class="flex items-center space-x-2">
                      <label for="start_hours_after_login" class="text-sm text-green-800">{{ trans('Delay after login:') }}</label>
                      <input
                          v-model.number="formData.start_hours_after_login"
                          :class="errorBorder('start_hours_after_login')"
                          type="number"
                          id="start_hours_after_login"
                          min="0"
                          max="168"
                          step="1"
                          class="w-20 px-2 py-1 text-sm border border-green-300 rounded-md focus:ring-green-500 focus:border-green-500"
                      />
                      <span class="text-sm text-green-800">{{ trans('hours') }}</span>
                      <span class="text-xs text-green-600">({{ trans('0 = immediately') }})</span>
                    </div>
                    <p v-if="!isWholeNumber(formData.start_hours_after_login)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                    <p class="mt-1 text-xs text-green-600">
                      {{ trans('Starts at the participant\'s first login time plus the delay') }}
                    </p>
                  </div>
                  <p v-else class="mt-1 ml-6 text-xs text-green-700">
                    {{ trans('Each participant will have their own start date based on their first login') }}
                  </p>
                </div>

                <div v-if="!formData.start_on_first_login" id="start-date-fields" class="grid grid-cols-2 gap-4">
                  <div>
                    <label class="block text-sm font-medium text-gray-700">{{ trans('Start Date') }} *</label>
                    <input
                        v-model="formData.start_date_time.date"
                        :class="errorBorder('start_date')"
                        type="date"
                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                    />
                  </div>
                  <div>
                    <label class="block text-sm font-medium text-gray-700">{{ trans('Start Time') }} *</label>
                    <input
                        v-model="formData.start_date_time.time"
                        type="time"
                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                    />
                  </div>
                  <p class="col-span-2 -mt-2 text-xs text-amber-600" data-test="same-start-note">({{ trans('Same start date and time for everyone') }})</p>
                </div>
              </div>
              <!-- Calculate End Date Dynamically Checkbox -->
              <div v-if="formData.type === 'repeating'" class="space-y-2">
                <div class="flex items-center">
                  <input
                      v-model="formData.use_dynamic_end_date"
                      type="checkbox"
                      id="use_dynamic_end_date"
                      class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
                  />
                  <label for="use_dynamic_end_date" class="ml-2 block text-sm text-gray-700">
                    {{ trans('Calculate individual end dates per participant') }}
                  </label>
                </div>
                <p v-if="formData.use_dynamic_end_date && !calculatedEndDate" class="ml-6 text-xs text-orange-600">
                  {{ trans('Fill in Start Date, Questionnaire Opportunities per Participant, and Max Daily Submits to auto-calculate') }}
                </p>

                <!-- Formula Display (Toggleable) -->
                <div v-if="formData.use_dynamic_end_date" class="ml-6 mt-3">
                  <button
                      type="button"
                      @click="showFormula = !showFormula"
                      class="flex items-center gap-1 text-xs text-blue-600 hover:text-blue-800 transition-colors"
                  >
                    <svg
                        class="w-4 h-4 transition-transform"
                        :class="{ 'rotate-90': showFormula }"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                    </svg>
                    {{ trans('Show calculation formula') }}
                  </button>
                  <div v-if="showFormula" class="mt-2 p-3 bg-blue-50 border border-blue-200 rounded-lg">
                    <p class="text-xs text-amber-700 font-medium mb-2">
                      {{ trans('Example calculation per participant (actual dates calculated at login):') }}
                    </p>
                    <div class="font-mono text-sm text-blue-900 space-y-1">
                      <div class="flex items-center gap-2">
                        <span class="text-blue-600">{{ trans('Duration') }}</span>
                        <span>=</span>
                        <span class="text-blue-500 font-bold">[</span>
                        <span class="px-2 py-0.5 bg-white rounded border border-blue-200" :class="formData.max_total_submits ? 'text-blue-900' : 'text-gray-400'">
                          {{ formData.max_total_submits || '?' }}
                        </span>
                        <span>÷</span>
                        <span class="px-2 py-0.5 bg-white rounded border border-blue-200" :class="formData.max_daily_submits ? 'text-blue-900' : 'text-gray-400'">
                          {{ formData.max_daily_submits || '?' }}
                        </span>
                        <span class="text-blue-500 font-bold">]</span>
                        <span>=</span>
                        <span class="px-2 py-0.5 bg-green-100 rounded border border-green-300 font-semibold" :class="calculatedDurationDays ? 'text-green-800' : 'text-gray-400'">
                          {{ calculatedDurationDays || '?' }} {{ trans('days') }}
                        </span>
                      </div>
                      <div class="flex items-center gap-2 pt-1">
                        <span class="text-blue-600">{{ trans('End') }}</span>
                        <span>=</span>
                        <span class="px-2 py-0.5 bg-white rounded border border-blue-200" :class="formData.start_on_first_login ? 'text-amber-600 italic' : (formData.start_date_time.date ? 'text-blue-900' : 'text-gray-400')">
                          {{ formData.start_on_first_login ? trans('First Login') : formatStartDateTime }}
                        </span>
                        <span>+</span>
                        <span class="px-2 py-0.5 bg-white rounded border border-blue-200" :class="calculatedDurationDays ? 'text-blue-900' : 'text-gray-400'">
                          {{ calculatedDurationDays || '?' }}
                        </span>
                        <span>=</span>
                        <span class="px-2 py-0.5 bg-green-100 rounded border border-green-300 font-semibold" :class="calculatedEndDateTime ? 'text-green-800' : 'text-gray-400'">
                          {{ calculatedEndDateTime || '?' }}
                        </span>
                      </div>
                    </div>
                    <p class="text-xs text-blue-600 mt-2">
                      <span class="font-bold">[ ]</span> = {{ trans('round up to nearest whole number') }}
                    </p>
                  </div>
                </div>
              </div>

              <!-- End Date/Time (for repeating): hidden with individual end dates, which are calculated per participant -->
              <div v-if="formData.type === 'repeating' && !formData.use_dynamic_end_date" id="end-date-fields" class="grid grid-cols-2 gap-4">
                <div>
                  <label class="block text-sm font-medium text-gray-700">{{ trans('End Date') }} *</label>
                  <input
                      v-model="formData.end_date_time.date"
                      type="date"
                      :class="errorBorder('end_date')"
                      class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                  />
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-700">{{ trans('End Time') }} *</label>
                  <input
                      v-model="formData.end_date_time.time"
                      type="time"
                      class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                  />
                </div>
                <p class="col-span-2 -mt-2 text-xs text-amber-600" data-test="same-end-note">({{ trans('Same end date and time for everyone') }})</p>
              </div>


              <!-- Repeating Questionnaire Options -->
              <div v-if="formData.type === 'repeating'" class="space-y-4 p-4 bg-gray-50 rounded-lg border border-gray-200">
                <h4 class="text-sm font-medium text-gray-900">{{ trans('Scheduling') }}</h4>

                <!-- Daily Start/End Time (moved to top) -->
                <div class="grid grid-cols-2 gap-4">
                  <div>
                    <label class="block text-sm font-medium text-gray-700">{{ trans('Daily Start Time') }}</label>
                    <input
                        v-model="formData.daily_start_time"
                        type="time"
                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                    />
                    <p class="mt-1 text-xs text-gray-500">
                      {{ trans('Questionnaires available from {time} each day').replace('{time}', formData.daily_start_time || '09:00') }}
                    </p>
                  </div>
                  <div>
                    <label class="block text-sm font-medium text-gray-700">{{ trans('Daily End Time') }}</label>
                    <input
                        v-model="formData.daily_end_time"
                        type="time"
                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                    />
                    <p class="mt-1 text-xs text-gray-500">
                      {{ trans('Questionnaires available until {time} each day').replace('{time}', formData.daily_end_time || '21:00') }}
                    </p>
                  </div>
                </div>

                <!-- Other options -->
                <div class="grid grid-cols-2 gap-4">
                  <div>
                    <label class="block text-sm font-medium text-gray-700">{{ trans('Interval duration (hours)') }}</label>
                    <input
                        v-model.number="formData.daily_interval_duration"
                        :class="errorBorder('daily_interval_duration')"
                        type="number"
                        min="1"
                        max="24"
                        step="1"
                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                    />
                    <p v-if="!isWholeNumber(formData.daily_interval_duration)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                    <p class="mt-1 text-xs text-gray-500">
                      {{ trans('Day divided into intervals. Only 1 questionnaire per interval.') }}
                      <span class="block mt-0.5 text-gray-400">{{ trans('Example: 3 intervals = 4 hours each for 12 daily active hours') }}</span>
                    </p>
                  </div>
                  <div>
                    <label class="block text-sm font-medium text-gray-700">{{ trans('Minimum Break Between Questionnaires (minutes)') }}</label>
                    <input
                        v-model.number="formData.min_break_between"
                        :class="errorBorder('min_break_between')"
                        type="number"
                        min="0"
                        step="1"
                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                    />
                    <p v-if="!isWholeNumber(formData.min_break_between)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                    <p class="mt-1 text-xs text-gray-500">
                      {{ trans('Minimum time between submissions to avoid overlapping time frames in experience sampling.') }}
                    </p>
                  </div>
                  <div>
                    <label class="block text-sm font-medium text-gray-700">
                      {{ trans('Maximum Submissions per Day') }}
                      <span v-if="numberOfIntervals > 0" class="text-xs font-normal text-gray-500 ml-1">({{ trans('max') }}: {{ numberOfIntervals }})</span>
                    </label>
                    <input
                        v-model.number="formData.max_daily_submits"
                        :class="errorBorder('max_daily_submits')"
                        type="number"
                        min="1"
                        :max="numberOfIntervals || undefined"
                        step="1"
                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                    />
                    <p v-if="!isWholeNumber(formData.max_daily_submits)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                    <p v-if="formData.max_daily_submits > numberOfIntervals && numberOfIntervals > 0" class="mt-1 text-xs text-red-600">
                      {{ trans('Cannot exceed number of intervals') }} ({{ numberOfIntervals }})
                    </p>
                    <p v-else class="mt-1 text-xs text-gray-500">
                      {{ trans('Maximum submissions allowed per day. Must be less than or equal to number of intervals.') }}
                    </p>
                  </div>
                  <div>
                    <label class="block text-sm font-medium text-gray-700">{{ trans('Questionnaire Opportunities per Participant') }}</label>
                    <input
                        v-model.number="formData.max_total_submits"
                        :class="errorBorder('max_total_submits')"
                        type="number"
                        min="1"
                        step="1"
                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                    />
                    <p v-if="!isWholeNumber(formData.max_total_submits)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                    <p class="mt-1 text-xs text-gray-500">
                      {{ trans('Total number of repeating questionnaire prompts each participant should have the opportunity to react to. The end date and time will be calculated individually based on this value.') }}
                    </p>
                  </div>
                  <div>
                    <label class="block text-sm font-medium text-gray-700">{{ trans('Questionnaire Available At') }}</label>
                    <select
                        v-model="formData.quest_available_at"
                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                    >
                      <option value="startOfInterval">{{ trans('Start of Interval') }}</option>
                      <option value="randomTimeWithinInterval">{{ trans('Random Time Within Interval') }}</option>
                    </select>
                    <p class="mt-1 text-xs text-gray-500">
                      <span class="block">{{ trans('Start: Available at 9:00, 13:00, 17:00') }}</span>
                      <span class="block mt-0.5 text-gray-400">{{ trans('Random: Available at random time within each interval') }}</span>
                    </p>
                    <div id="interval-availability-note" class="mt-2 p-2.5 bg-blue-50 border border-blue-200 rounded text-xs text-blue-800 leading-relaxed">
                      {{ trans('Questionnaires are only available until the end of the current interval. Participants are not informed that/when a questionnaire has become unavailable to avoid revealing the schedule.') }}
                    </div>
                  </div>
                </div>

                <!-- Schedule Preview -->
                <SchedulePreview
                  :type="formData.type"
                  :daily-interval-duration="formData.daily_interval_duration"
                  :daily-start-time="formData.daily_start_time"
                  :daily-end-time="formData.daily_end_time"
                  :min-break-between="formData.min_break_between"
                  :max-daily-submits="formData.max_daily_submits"
                  :max-total-submits="formData.max_total_submits"
                  :quest-available-at="formData.quest_available_at"
                  :start-on-first-login="formData.start_on_first_login"
                  :use-dynamic-end-date="formData.use_dynamic_end_date"
                />
              </div>

              <!-- Notification Settings — hidden for data-donation questionnaires:
                   the app leaves them out of its schedule lists, so it always
                   shows the progress bar and sends no notifications for them. -->
              <p v-if="dataDonationType !== 'none'" id="donation-progress-notifications-note" class="text-xs text-gray-500">
                {{ trans('The app always shows the progress bar and sends no notifications for data donation questionnaires.') }}
              </p>
              <div v-else class="space-y-3">
                <div class="flex items-center">
                  <input
                      v-model="formData.show_progress_bar"
                      type="checkbox"
                      id="show_progress_bar"
                      class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
                  />
                  <label for="show_progress_bar" class="ml-2 block text-sm text-gray-700">
                    {{ trans('Show Progress Bar') }}
                  </label>
                </div>

                <div class="flex items-center">
                  <input
                      v-model="formData.show_notifications"
                      type="checkbox"
                      id="show_notifications"
                      class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
                  />
                  <label for="show_notifications" class="ml-2 block text-sm text-gray-700">
                    {{ trans('Show Notifications') }}
                  </label>
                </div>

                <div v-if="formData.show_notifications">
                  <label for="notification_text" class="block text-sm font-medium text-gray-700">{{ trans('Notification Text') }}</label>
                  <input
                      v-model="formData.notification_text"
                      type="text"
                      id="notification_text"
                      class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                      :placeholder="trans('Time for your questionnaire!')"
                  />
                </div>

                <div id="notification-persistence-note" class="p-2.5 bg-blue-50 border border-blue-200 rounded text-xs text-blue-800 leading-relaxed">
                  {{ trans('Note: Notifications do not disappear automatically once the current questionnaire is not available anymore.') }}
                </div>
              </div>

              <!-- Data Donation Settings: single questionnaires only. -->
              <div v-if="formData.type === 'single'" id="data-donation-settings" class="space-y-3 p-4 bg-blue-50 rounded-lg border border-blue-200">
                <h4 class="text-sm font-medium text-gray-900">{{ trans('Data Donation Settings') }}</h4>
                <div id="data-donation-help" class="p-3 bg-blue-100 border-l-4 border-blue-500 rounded text-sm text-blue-900 leading-relaxed">
                  {{ trans('Data donations in MART are designed to be as unintrusive as possible. Hence, they only show directly after another questionnaire (either single or repeating) with an optional minimum break in-between. Only one questionnaire per project can be marked for each platform.') }}
                </div>

                <div class="space-y-2">
                  <div class="flex items-center">
                    <input
                        v-model="dataDonationType"
                        type="radio"
                        id="data_donation_none"
                        value="none"
                        class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300"
                    />
                    <label for="data_donation_none" class="ml-2 block text-sm text-gray-700">
                      {{ trans('Not a data donation questionnaire') }}
                    </label>
                  </div>

                  <div class="flex items-center">
                    <input
                        v-model="dataDonationType"
                        type="radio"
                        id="data_donation_ios"
                        value="ios"
                        class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300"
                    />
                    <label for="data_donation_ios" class="ml-2 block text-sm text-gray-700">
                      <span class="inline-flex items-center">
                        <svg class="w-4 h-4 mr-1 text-gray-600" fill="currentColor" viewBox="0 0 24 24"><path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 17 2.94 12.45 4.7 9.39c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.81-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M13 3.5c.73-.83 1.94-1.46 2.94-1.5.13 1.17-.34 2.35-1.04 3.19-.69.85-1.83 1.51-2.95 1.42-.15-1.15.41-2.35 1.05-3.11z"/></svg>
                        {{ trans('iOS Data Donation Questionnaire') }}
                      </span>
                    </label>
                  </div>

                  <div class="flex items-center">
                    <input
                        v-model="dataDonationType"
                        type="radio"
                        id="data_donation_android"
                        value="android"
                        class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300"
                    />
                    <label for="data_donation_android" class="ml-2 block text-sm text-gray-700">
                      <span class="inline-flex items-center">
                        <svg class="w-4 h-4 mr-1 text-green-600" fill="currentColor" viewBox="0 0 24 24"><path d="M17.6 9.48l1.84-3.18c.16-.31.04-.69-.26-.85-.29-.15-.65-.06-.83.22l-1.88 3.24c-1.39-.59-2.94-.92-4.56-.92-1.6 0-3.15.32-4.53.9L5.47 5.67c-.17-.29-.53-.39-.83-.24-.3.16-.43.54-.27.85L6.23 9.5C3.27 11.17 1.36 14.1 1 17.5h22c-.36-3.38-2.27-6.3-5.4-8.02zM7 15c-.55 0-1-.45-1-1s.45-1 1-1 1 .45 1 1-.45 1-1 1zm10 0c-.55 0-1-.45-1-1s.45-1 1-1 1 .45 1 1-.45 1-1 1z"/></svg>
                        {{ trans('Android Data Donation Questionnaire') }}
                      </span>
                    </label>
                  </div>
                </div>

                <!-- One break for the project, shared by the iOS and the
                     Android data donation questionnaire. -->
                <div v-if="dataDonationType !== 'none'">
                  <label for="data-donation-break" class="block text-sm font-medium text-gray-700">{{ trans('Minimum break between data donation questionnaires (hours)') }}</label>
                  <input
                      v-model.number="dataDonationBreakHours"
                      :class="errorBorder('data_donation_break')"
                      type="number"
                      id="data-donation-break"
                      min="0"
                      step="any"
                      class="mt-1 block w-48 px-3 py-2 text-sm border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                  />
                  <p class="mt-1 text-xs text-gray-500">{{ trans('How long a participant waits after a data donation before the next one. It applies to both platforms. Leave empty for no break.') }}</p>
                </div>

                <!-- Explanatory note when a donation platform is picked.
                     Sits inside the donation block so it appears right where
                     the user just toggled, making clear *why* the scheduling
                     fields above disappeared. -->
                <div v-if="dataDonationType !== 'none'" id="data-donation-note" class="mt-2 p-2.5 bg-blue-100 rounded text-xs text-blue-800 leading-relaxed">
                  {{ trans('Type, scheduling and login-relative options above don\'t apply and are hidden.') }}
                </div>
              </div>
            </div>

            <!-- Questions Builder -->
            <div class="pt-6 border-t border-gray-200">
              <div class="mb-4">
                <div class="flex items-center justify-between">
                  <h4 class="text-md font-medium text-gray-900">{{ trans('Items') }}</h4>
                  <div v-if="formData.questions.length" class="flex items-center gap-3 text-xs">
                    <button
                        type="button"
                        id="reassign-item-ids"
                        @click="reassignItemIds"
                        :disabled="idsLocked"
                        :title="trans('Number the items 1, 2, 3 and so on, in the order of the list.')"
                        class="text-blue-600 hover:text-blue-800 disabled:text-gray-400 disabled:cursor-not-allowed"
                    >{{ trans('Reassign IDs 1..N') }}</button>
                    <button type="button" id="collapse-all-items" @click="collapseAll" class="text-blue-600 hover:text-blue-800">{{ trans('Collapse all') }}</button>
                    <button type="button" id="expand-all-items" @click="expandAll" class="text-blue-600 hover:text-blue-800">{{ trans('Expand all') }}</button>
                  </div>
                </div>
                <p v-if="idsLocked" id="item-ids-locked-note" class="mt-1 text-xs text-gray-600">
                  {{ trans('This questionnaire already has answers, so the IDs of its saved items can\'t change: the app files answers under them. You can still move items and add new ones.') }}
                </p>
                <!-- The app counts a jump's items and a randomization group's
                     members by position. A warning only: the move is saved. -->
                <p v-if="jumpMovedOver" id="question-order-jump-warning" class="mt-1 text-xs text-amber-700">
                  {{ trans('A move changed which items a jump skips: the app counts the items to skip by position. Check the jump settings.') }}
                </p>
                <p v-if="groupMovedApart" id="question-order-group-warning" class="mt-1 text-xs text-amber-700">
                  {{ trans('A move split a randomization group: the app only shuffles consecutive items with the same group number. Keep the group\'s items together.') }}
                </p>
              </div>

              <!-- Questions List -->
              <div v-if="formData.questions.length === 0" class="text-center py-8 text-gray-500 bg-gray-50 rounded-lg border-2 border-dashed border-gray-300">
                <svg class="mx-auto h-10 w-10 text-gray-400 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <p class="text-sm">{{ trans('No items added yet. Click "Add Item" to get started.') }}</p>
              </div>

              <div v-else class="space-y-4">
                <div
                    v-for="(question, index) in formData.questions"
                    :key="questionKey(question)"
                    class="border-2 border-gray-200 rounded-lg p-4 space-y-4 hover:border-blue-300 transition-colors duration-150"
                    :class="{'border-red-300! bg-red-50': showsQuestionError(index)}"
                >
                  <!-- Question Header -->
                  <div class="flex justify-between items-start">
                    <div class="flex items-center space-x-2 min-w-0">
                      <button
                          type="button"
                          :id="'toggle-item-' + index"
                          @click="toggleCollapsed(question)"
                          :aria-expanded="!isCollapsed(question)"
                          :aria-controls="'item-body-' + index"
                          :title="isCollapsed(question) ? trans('Expand item') : trans('Collapse item')"
                          class="text-gray-500 hover:text-gray-900 hover:bg-gray-100 p-1 rounded transition-colors"
                      >
                        <svg class="w-4 h-4 transition-transform" :class="{ '-rotate-90': isCollapsed(question) }" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                      </button>
                      <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-blue-100 text-blue-800 text-xs font-semibold">
                        {{ index + 1 }}
                      </span>
                      <span class="text-sm font-medium text-gray-700">{{ trans('Item') }}</span>
                      <!-- The app gets this ID as itemId and files the answers
                           under it, so moving the item keeps it. -->
                      <label class="inline-flex items-center gap-1 text-xs text-gray-500" :title="trans('The app files answers under this ID. Moving the item keeps it.')">
                        {{ trans('ID') }}
                        <input
                            :id="'item-id-input-' + index"
                            type="number"
                            min="1"
                            max="999"
                            step="1"
                            v-model.number="question.itemId"
                            :disabled="itemIdLocked(question)"
                            class="w-16 rounded-sm border-gray-300 px-1 py-0.5 text-xs font-mono disabled:bg-gray-100 disabled:text-gray-500"
                            :class="itemErrorBorder(index, 'item_id')"
                        />
                      </label>
                      <span v-if="question.type === 'display'" :id="'item-id-note-' + index" class="text-xs text-gray-400">{{ trans('Text only: the app gets no ID') }}</span>
                      <span v-if="isCollapsed(question)" :id="'item-preview-' + index" class="truncate text-sm text-gray-600">{{ itemPreview(question) }}</span>
                      <span v-if="question.uuid" class="text-xs text-gray-400" :title="trans('Existing item with UUID')">
                        <svg class="w-3 h-3 inline" fill="currentColor" viewBox="0 0 20 20">
                          <path fill-rule="evenodd" d="M6.267 3.455a3.066 3.066 0 001.745-.723 3.066 3.066 0 013.976 0 3.066 3.066 0 001.745.723 3.066 3.066 0 012.812 2.812c.051.643.304 1.254.723 1.745a3.066 3.066 0 010 3.976 3.066 3.066 0 00-.723 1.745 3.066 3.066 0 01-2.812 2.812 3.066 3.066 0 00-1.745.723 3.066 3.066 0 01-3.976 0 3.066 3.066 0 00-1.745-.723 3.066 3.066 0 01-2.812-2.812 3.066 3.066 0 00-.723-1.745 3.066 3.066 0 010-3.976 3.066 3.066 0 00.723-1.745 3.066 3.066 0 012.812-2.812zm7.44 5.252a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                        </svg>
                      </span>
                    </div>
                    <div class="flex items-center space-x-1">
                      <button
                          type="button"
                          :id="'move-up-' + index"
                          @click="moveQuestion(index, -1)"
                          :disabled="!canMoveQuestion(index, -1)"
                          class="text-gray-500 hover:text-gray-900 hover:bg-gray-100 p-1 rounded transition-colors disabled:opacity-30 disabled:cursor-not-allowed disabled:hover:bg-transparent"
                          :title="trans('Move item up')"
                      >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path>
                        </svg>
                      </button>
                      <button
                          type="button"
                          :id="'move-down-' + index"
                          @click="moveQuestion(index, 1)"
                          :disabled="!canMoveQuestion(index, 1)"
                          class="text-gray-500 hover:text-gray-900 hover:bg-gray-100 p-1 rounded transition-colors disabled:opacity-30 disabled:cursor-not-allowed disabled:hover:bg-transparent"
                          :title="trans('Move item down')"
                      >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                      </button>
                      <button
                          type="button"
                          @click="removeQuestion(index)"
                          class="text-red-600 hover:text-red-900 hover:bg-red-50 p-1 rounded transition-colors"
                          :title="trans('Delete item')"
                      >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                        </svg>
                      </button>
                    </div>
                  </div>

                  <div v-show="!isCollapsed(question)" :id="'item-body-' + index" class="space-y-4">
                  <!-- Question Text -->
                  <div>
                    <label class="block text-sm font-medium text-gray-700">{{ trans('Item Text') }} *</label>
                    <textarea
                        v-model="question.text"
                        :class="itemErrorBorder(index, 'text')"
                        rows="2"
                        class="mt-1 block w-full px-4 py-3 rounded-md shadow-xs border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200"
                        :placeholder="trans('Enter your item text')"
                    ></textarea>
                    <p class="mt-1 text-xs text-gray-500">{{ trans('HTML formatting supported (e.g., <b>, <i>, <br>)') }}</p>
                  </div>

                  <!-- Image/Video URLs -->
                  <div class="grid grid-cols-2 gap-4">
                    <div>
                      <label class="block text-sm font-medium text-gray-700">{{ trans('Image URL (Optional)') }}</label>
                      <input
                          type="url"
                          v-model="question.imageUrl"
                          class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                          :placeholder="trans('https://example.com/image.jpg')"
                      />
                      <p class="mt-1 text-xs text-gray-500">
                        {{ trans('Image shown above the item') }}
                      </p>
                    </div>
                    <div>
                      <label class="block text-sm font-medium text-gray-700">{{ trans('Video URL (Optional)') }}</label>
                      <input
                          type="url"
                          v-model="question.videoUrl"
                          class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                          :placeholder="trans('https://example.com/video.mp4')"
                      />
                      <p class="mt-1 text-xs text-gray-500">
                        {{ trans('Video shown above the item') }}
                      </p>
                    </div>
                    <!-- Saved only with a video: the app shows it on the video. -->
                    <div v-if="question.videoUrl && question.videoUrl.trim()">
                      <label :for="'poster-url-' + index" class="block text-sm font-medium text-gray-700">{{ trans('Poster image URL (Optional)') }}</label>
                      <input
                          type="url"
                          :id="'poster-url-' + index"
                          v-model="question.posterUrl"
                          class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                          :placeholder="trans('https://example.com/poster.jpg')"
                      />
                      <p class="mt-1 text-xs text-gray-500">
                        {{ trans('Still image shown until the video plays. Not used for YouTube or Vimeo links.') }}
                      </p>
                    </div>
                  </div>

                  <!-- Randomization: none, a random position, or a randomization
                       group. The app ignores the random position of an item in a
                       group, so the two are exclusive. -->
                  <div :id="'randomization-' + index">
                    <span class="block text-sm font-medium text-gray-700">{{ trans('Randomization') }}</span>
                    <div class="mt-1 flex flex-wrap gap-x-6 gap-y-1">
                      <label v-for="mode in randomizationModes" :key="mode.value" class="inline-flex items-center text-sm text-gray-700">
                        <input
                            type="radio"
                            :id="'randomization-' + mode.value + '-' + index"
                            :name="'randomization-' + index"
                            :value="mode.value"
                            :checked="question.randomizationMode === mode.value"
                            @change="setRandomizationMode(question, mode.value)"
                            class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300"
                        />
                        <span class="ml-2">{{ trans(mode.label) }}</span>
                      </label>
                    </div>
                    <p v-if="question.randomizationMode === 'position'" class="mt-1 text-xs text-gray-500">
                      {{ trans('The app moves this item to a random place between the first and the last item.') }}
                    </p>
                    <div v-if="question.randomizationMode === 'group'" class="mt-2">
                      <label :for="'randomization-group-number-' + index" class="block text-sm font-medium text-gray-700">{{ trans('Randomization group') }} *</label>
                      <input
                          type="number"
                          :id="'randomization-group-number-' + index"
                          v-model.number="question.randomizationGroupId"
                          :class="itemErrorBorder(index, 'randomizationGroupId')"
                          min="1"
                          step="1"
                          class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                          :placeholder="trans('e.g., 1')"
                      />
                      <p v-if="!isWholeNumber(question.randomizationGroupId)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                      <p class="mt-1 text-xs text-gray-500">
                        {{ trans('Items with same group number will be randomized together.') }}
                      </p>
                    </div>
                  </div>

                  <!-- Item Group -->
                  <div>
                    <label class="block text-sm font-medium text-gray-700">{{ trans('Item Group (Optional)') }}</label>
                    <input
                        type="text"
                        v-model="question.itemGroup"
                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                        :placeholder="trans('e.g., 1 or intro')"
                    />
                    <p class="mt-1 text-xs text-gray-500">
                      {{ trans('Items with same group value will be shown together on one page. Leave empty to show this item only on a single page.') }}
                    </p>
                  </div>

                  <!-- Mandatory Checkbox (not shown for display type) -->
                  <div v-if="question.type !== 'display'" class="flex items-center">
                    <input
                        type="checkbox"
                        :id="'mandatory-' + index"
                        v-model="question.mandatory"
                        class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
                    />
                    <label :for="'mandatory-' + index" class="ml-2 block text-sm text-gray-700">
                      {{ trans('Mandatory item') }}
                    </label>
                  </div>

                  <!-- Question Type -->
                  <div>
                    <label class="block text-sm font-medium text-gray-700">{{ trans('Item Type') }} *</label>
                    <select
                        v-model="question.type"
                        :class="itemErrorBorder(index, 'type')"
                        @change="question.defaultValue = ''"
                        class="mt-1 block w-full px-4 py-3 rounded-md shadow-xs border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200"
                    >
                      <option disabled value="">{{ trans('Select type...') }}</option>
                      <option value="display">{{ trans('Display Text Only') }}</option>
                      <option value="text">{{ trans('Text Field') }}</option>
                      <option value="textarea">{{ trans('Text Area') }}</option>
                      <option value="number">{{ trans('Number') }}</option>
                      <option value="range">{{ trans('Range/Slider') }}</option>
                      <option value="rangeValues">{{ trans('Slider with Labels') }}</option>
                      <option value="radio">{{ trans('Single Choice') }}</option>
                      <option value="checkbox">{{ trans('Multiple Choice') }}</option>
                      <option value="photoUpload">{{ trans('Photo Upload') }}</option>
                      <option value="audioUpload">{{ trans('Audio Recording/Upload') }}</option>
                      <option value="videoUpload">{{ trans('Video Upload') }}</option>
                      <option value="fileUpload">{{ trans('File Upload') }}</option>
                    </select>
                    <p v-if="question.type === 'display'" class="mt-1 text-xs text-blue-600">
                      {{ trans('This item will show text without requiring an answer (instructions, headers, etc.)') }}
                    </p>

                    <!-- Answer options shown disabled, as Directus can. The app greys
                         out the options of an item without an itemId. -->
                    <!-- Hidden for now (26.11 meeting); set showDisplaySelectionSetting to bring it back. -->
                    <div v-if="question.type === 'display' && showDisplaySelectionSetting" class="mt-3 space-y-2">
                      <div class="flex items-center">
                        <input
                            type="checkbox"
                            :id="'display-selection-' + index"
                            :checked="!!question.displaySelection"
                            @change="question.displaySelection = $event.target.checked ? 'radio' : ''"
                            class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
                        />
                        <label :for="'display-selection-' + index" class="ml-2 block text-sm text-gray-700">
                          {{ trans('Show answering options (disabled)') }}
                        </label>
                      </div>
                      <div v-if="question.displaySelection" class="ml-6">
                        <select
                            :id="'display-selection-type-' + index"
                            v-model="question.displaySelection"
                            class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                        >
                          <option value="radio">{{ trans('Single Choice') }}</option>
                          <option value="checkbox">{{ trans('Multiple Choice') }}</option>
                        </select>
                        <p class="mt-1 text-xs text-gray-500">
                          {{ trans('Participants see the answering options but cannot pick one, and nothing is recorded.') }}
                        </p>
                      </div>
                    </div>
                  </div>

                  <!-- Placeholder (for text/textarea) -->
                  <div v-if="question.type === 'text' || question.type === 'textarea'">
                    <label class="block text-sm font-medium text-gray-700">{{ trans('Placeholder (Optional)') }}</label>
                    <input
                        type="text"
                        v-model="question.placeholder"
                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                        :placeholder="trans('e.g., Enter your answer here...')"
                    />
                    <p class="mt-1 text-xs text-gray-500">
                      {{ trans('Hint text shown in the input field before the user types.') }}
                    </p>
                  </div>

                  <!-- Number Options -->
                  <div v-if="question.type === 'number'" class="space-y-3 p-4 bg-gray-50 rounded-lg border border-gray-200">
                    <h4 class="text-sm font-medium text-gray-900">{{ trans('Number Input Options') }}</h4>
                    <div class="grid grid-cols-3 gap-4">
                      <div>
                        <label class="block text-sm font-medium text-gray-700">{{ trans('Min Value') }}</label>
                        <input
                            type="number"
                            v-model.number="question.config.minValue"
                            step="1"
                            :class="itemErrorBorder(index, 'minValue')"
                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                            :placeholder="trans('e.g., 0')"
                        />
                    <p v-if="!isWholeNumber(question.config.minValue)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                      </div>
                      <div>
                        <label class="block text-sm font-medium text-gray-700">{{ trans('Max Value') }}</label>
                        <input
                            type="number"
                            v-model.number="question.config.maxValue"
                            step="1"
                            :class="itemErrorBorder(index, 'maxValue')"
                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                            :placeholder="trans('e.g., 100')"
                        />
                    <p v-if="!isWholeNumber(question.config.maxValue)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                      </div>
                      <div>
                        <label class="block text-sm font-medium text-gray-700">{{ trans('Max Digits (Optional)') }}</label>
                        <input
                            type="number"
                            v-model.number="question.config.maxDigits"
                            step="1"
                            :class="itemErrorBorder(index, 'maxDigits')"
                            min="1"
                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                            :placeholder="trans('e.g., 5')"
                        />
                    <p v-if="!isWholeNumber(question.config.maxDigits)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                      </div>
                    </div>
                    <p class="mt-1 text-xs text-gray-500">
                      {{ trans('Min/Max values limit the allowed range. Max Digits limits input length (e.g., 3 allows max 999).') }}
                    </p>
                  </div>

                  <!-- Range Options -->
                  <div v-if="question.type === 'range'" class="grid grid-cols-3 gap-4">
                    <div>
                      <label class="block text-sm font-medium text-gray-700">{{ trans('Min Value') }}</label>
                      <input
                          type="number"
                          v-model.number="question.config.minValue"
                          step="1"
                          :class="itemErrorBorder(index, 'minValue')"
                          class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                      />
                  <p v-if="!isWholeNumber(question.config.minValue)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                    </div>
                    <div>
                      <label class="block text-sm font-medium text-gray-700">{{ trans('Max Value') }}</label>
                      <input
                          type="number"
                          v-model.number="question.config.maxValue"
                          step="1"
                          :class="itemErrorBorder(index, 'maxValue')"
                          class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                      />
                  <p v-if="!isWholeNumber(question.config.maxValue)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                    </div>
                    <div>
                      <label class="block text-sm font-medium text-gray-700">{{ trans('Steps') }}</label>
                      <input
                          type="number"
                          v-model.number="question.config.steps"
                          class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                      />
                    </div>
                  </div>

                  <!-- Choice Options (labels for a slider with labels, or a display
                       item's disabled options) -->
                  <div v-if="showsOptions(question)" class="space-y-3">
                    <label class="block text-sm font-medium text-gray-700">
                      {{ question.type === 'rangeValues' ? trans('Labels') : trans('Answering Options') }}
                    </label>
                    <p v-if="question.type === 'rangeValues'" class="text-xs text-gray-500">
                      {{ trans('One label per slider step, from left to right. A label can be blank. At least 2 steps.') }}
                    </p>
                    <div v-for="(answer, aIndex) in question.answers" :key="aIndex" class="flex items-center space-x-2">
                      <span class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-gray-200 text-gray-700 text-sm font-medium flex-shrink-0">
                        {{ aIndex + 1 }}
                      </span>
                      <input
                          type="text"
                          v-model="question.answers[aIndex]"
                          :class="itemErrorBorder(index, 'answers')"
                          class="flex-1 px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                          :placeholder="trans('Enter answering option text')"
                      />
                      <button
                          v-if="question.answers.length > 1"
                          @click="removeOption(index, aIndex)"
                          class="p-2 text-red-500 hover:bg-red-50 rounded-full"
                      >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                      </button>
                    </div>
                    <button
                        @click="addOption(index)"
                        class="inline-flex items-center px-3 py-2 text-sm font-medium text-blue-500 bg-blue-50 rounded-md hover:bg-blue-100"
                    >
                      <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                      </svg>
                      {{ trans('Add Answering Option') }}
                    </button>

                    <!-- Randomize Answers Checkbox (choices only: not for a slider
                         with labels or a display item) -->
                    <div v-if="question.type === 'radio' || question.type === 'checkbox'" class="flex items-center mt-3 pt-3 border-t border-gray-200">
                      <input
                          type="checkbox"
                          :id="'randomize-answers-' + index"
                          v-model="question.randomizeAnswers"
                          class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
                      />
                      <label :for="'randomize-answers-' + index" class="ml-2 block text-sm text-gray-700">
                        {{ trans('Randomize answering options') }}
                      </label>
                    </div>

                    <!-- Include "Other" Text Field Checkbox (not for a slider with labels) -->
                    <div v-if="question.type !== 'rangeValues'" class="flex items-center mt-2">
                      <input
                          type="checkbox"
                          :id="'include-other-' + index"
                          v-model="question.includeOtherOption"
                          class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
                      />
                      <label :for="'include-other-' + index" class="ml-2 block text-sm text-gray-700">
                        {{ trans('Include "Other" answering option with text field') }}
                      </label>
                    </div>
                    <!-- Custom label for "Other" option -->
                    <div v-if="question.includeOtherOption && question.type !== 'rangeValues'" class="mt-2 ml-6">
                      <label class="block text-sm font-medium text-gray-700">{{ trans('"Other" Answering Option Label') }}</label>
                      <input
                          type="text"
                          v-model="question.otherOptionLabel"
                          class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                          :placeholder="trans('e.g., Other, Sonstiges, Autre...')"
                      />
                      <p class="mt-1 text-xs text-gray-500">
                        {{ trans('Custom label text shown for the "Other" answering option. Leave empty for default.') }}
                      </p>
                      <label class="mt-3 block text-sm font-medium text-gray-700">{{ trans('"Other" Text Field') }}</label>
                      <select
                          v-model="question.otherTextType"
                          class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                      >
                        <option value="text">{{ trans('Single line') }}</option>
                        <option value="textarea">{{ trans('Multiple lines') }}</option>
                      </select>
                    </div>
                  </div>

                  <!-- Default Value -->
                  <div v-if="hasDefaultValue(question.type)">
                    <label class="block text-sm font-medium text-gray-700">{{ trans('Default Value (Optional)') }}</label>
                    <!-- A slider's labels can be blank or repeat, so its default is a position. -->
                    <select
                        v-if="question.type === 'rangeValues'"
                        v-model="question.defaultValue"
                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                    >
                      <option value="">{{ trans('No default') }}</option>
                      <option
                          v-for="(answer, aIndex) in question.answers"
                          :key="aIndex"
                          :value="aIndex"
                      >
                        {{ aIndex + 1 }}{{ answer.trim() ? ': ' + answer : '' }}
                      </option>
                    </select>
                    <select
                        v-else-if="hasOptions(question.type)"
                        v-model="question.defaultValue"
                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                    >
                      <option value="">{{ trans('No default') }}</option>
                      <option
                          v-for="(answer, aIndex) in question.answers.filter(a => a.trim())"
                          :key="aIndex"
                          :value="answer"
                      >
                        {{ answer }}
                      </option>
                    </select>
                    <input
                        v-else-if="question.type === 'range' || question.type === 'number'"
                        type="number"
                        v-model.number="question.defaultValue"
                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                    />
                    <input
                        v-else
                        type="text"
                        v-model="question.defaultValue"
                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                    />
                    <p class="mt-1 text-xs text-gray-500">
                      {{ trans('Answer already filled in when the item opens.') }}
                    </p>
                    <p v-if="question.type === 'rangeValues'" class="mt-1 text-xs text-gray-500">
                      {{ trans('Without a default, nothing is recorded until the participant moves the slider.') }}
                    </p>
                  </div>

                  <!-- Timer Options (all question types except a plain display item,
                       which has no scale to carry a timer) -->
                  <div v-if="question.type !== 'display' || showsDisabledOptions(question)" class="space-y-3 p-4 bg-amber-50 rounded-lg border border-amber-200">
                    <div class="flex items-center">
                      <input
                          type="checkbox"
                          :id="'use-timer-' + index"
                          v-model="question.useTimer"
                          class="h-4 w-4 text-amber-600 focus:ring-amber-400 border-gray-300 rounded"
                      />
                      <label :for="'use-timer-' + index" class="ml-2 block text-sm font-medium text-amber-900">
                        {{ trans('Timed item') }}
                      </label>
                    </div>

                    <!-- Conditional Timer Settings -->
                    <div v-if="question.useTimer" class="ml-6 space-y-3">
                      <div>
                        <label class="block text-sm font-medium text-amber-900">{{ trans('Time limit (seconds)') }}</label>
                        <input
                            type="number"
                            v-model.number="question.timerSeconds"
                            step="1"
                            :class="itemErrorBorder(index, 'timerSeconds')"
                            min="1"
                            class="mt-1 block w-full px-3 py-2 border border-amber-300 rounded-md shadow-xs focus:ring-amber-500 focus:border-amber-500"
                            :placeholder="trans('e.g., 30')"
                        />
                    <p v-if="!isWholeNumber(question.timerSeconds)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                        <p class="mt-1 text-xs text-amber-700">
                          {{ trans('Number of seconds allowed to answer this item.') }}
                        </p>
                      </div>

                      <div class="flex items-center">
                        <input
                            type="checkbox"
                            :id="'show-countdown-' + index"
                            v-model="question.showCountdown"
                            class="h-4 w-4 text-amber-600 focus:ring-amber-400 border-gray-300 rounded"
                        />
                        <label :for="'show-countdown-' + index" class="ml-2 block text-sm text-amber-900">
                          {{ trans('Show countdown to participant') }}
                        </label>
                      </div>
                    </div>
                  </div>

                  <!-- Photo Upload Options. Fields from martTypes.ts:
                       allowFileSelection (gallery pick), allowEditing (in-app crop), quality (0-100). -->
                  <div v-if="question.type === 'photoUpload'" class="space-y-3 p-4 bg-gray-50 rounded-lg border border-gray-200">
                    <h4 class="text-sm font-medium text-gray-900">{{ trans('Photo Upload Options') }}</h4>
                    <div class="flex items-center">
                      <input
                          type="checkbox"
                          v-model="question.config.photoUploadOptions.allowFileSelection"
                          :id="'photo_allow_file_selection_' + index"
                          class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
                      />
                      <label :for="'photo_allow_file_selection_' + index" class="ml-2 block text-sm text-gray-700">
                        {{ trans('Allow file selection from gallery') }}
                      </label>
                    </div>
                    <div class="flex items-center">
                      <input
                          type="checkbox"
                          v-model="question.config.photoUploadOptions.allowEditing"
                          :id="'photo_allow_editing_' + index"
                          class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
                      />
                      <label :for="'photo_allow_editing_' + index" class="ml-2 block text-sm text-gray-700">
                        {{ trans('Allow editing the photo') }}
                      </label>
                    </div>
                    <div>
                      <label class="block text-sm font-medium text-gray-700">{{ trans('Quality (optional)') }}</label>
                      <input
                          type="number"
                          v-model.number="question.config.photoUploadOptions.quality"
                          step="1"
                          :class="itemErrorBorder(index, 'quality')"
                          min="1"
                          max="100"
                          class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                          :placeholder="trans('e.g., 90')"
                      />
                  <p v-if="!isWholeNumber(question.config.photoUploadOptions.quality)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                      <p class="mt-1 text-xs text-gray-500">{{ trans('90 ≈ 1.5MB, 50 ≈ 0.5MB. Leave blank for the mobile default.') }}</p>
                    </div>
                  </div>

                  <!-- Audio Upload Options. Fields from martTypes.ts:
                       maxFileSize (MB), maxAudioLength (seconds), allowFileSelection. -->
                  <div v-if="question.type === 'audioUpload'" class="space-y-3 p-4 bg-gray-50 rounded-lg border border-gray-200">
                    <h4 class="text-sm font-medium text-gray-900">{{ trans('Audio Recording/Upload Options') }}</h4>
                    <div class="flex items-center">
                      <input
                          type="checkbox"
                          v-model="question.config.audioUploadOptions.allowFileSelection"
                          :id="'audio_allow_file_selection_' + index"
                          class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
                      />
                      <label :for="'audio_allow_file_selection_' + index" class="ml-2 block text-sm text-gray-700">
                        {{ trans('Allow file selection from device') }}
                      </label>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                      <div>
                        <label class="block text-sm font-medium text-gray-700">{{ trans('Max file size (MB, optional)') }}</label>
                        <input
                            type="number"
                            v-model.number="question.config.audioUploadOptions.maxFileSize"
                            step="any"
                            :class="itemErrorBorder(index, 'maxFileSize')"
                            min="1"
                            :max="maxFileSizeMb"
                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                            :placeholder="trans('e.g., 10')"
                        />
                        <p v-if="mediaFileSizeInvalid(question.config.audioUploadOptions.maxFileSize)" class="mt-1 text-xs text-red-600">{{ trans('An audio upload maximum file size must be between 1 and :limit MB.').replace(':limit', maxFileSizeMb) }}</p>
                      </div>
                      <div>
                        <label class="block text-sm font-medium text-gray-700">{{ trans('Max audio length (seconds, optional)') }}</label>
                        <input
                            type="number"
                            v-model.number="question.config.audioUploadOptions.maxAudioLength"
                            step="1"
                            :class="itemErrorBorder(index, 'maxAudioLength')"
                            min="1"
                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                            :placeholder="trans('e.g., 60')"
                        />
                    <p v-if="!isWholeNumber(question.config.audioUploadOptions.maxAudioLength)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                    <p v-if="mediaLengthTooShort(question.config.audioUploadOptions.maxAudioLength)" class="mt-1 text-xs text-red-600">{{ trans('Maximum audio length must be at least 1 second.') }}</p>
                      </div>
                    </div>
                  </div>

                  <!-- Video Upload Options. Fields from martTypes.ts:
                       allowFileSelection, maxVideoLength (seconds), maxFileSize (MB). -->
                  <div v-if="question.type === 'videoUpload'" class="space-y-3 p-4 bg-gray-50 rounded-lg border border-gray-200">
                    <h4 class="text-sm font-medium text-gray-900">{{ trans('Video Upload Options') }}</h4>
                    <div class="flex items-center">
                      <input
                          type="checkbox"
                          v-model="question.config.videoUploadOptions.allowFileSelection"
                          :id="'video_allow_file_selection_' + index"
                          class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
                      />
                      <label :for="'video_allow_file_selection_' + index" class="ml-2 block text-sm text-gray-700">
                        {{ trans('Allow file selection from device') }}
                      </label>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                      <div>
                        <label class="block text-sm font-medium text-gray-700">{{ trans('Max video length (seconds, optional)') }}</label>
                        <input
                            type="number"
                            v-model.number="question.config.videoUploadOptions.maxVideoLength"
                            step="1"
                            :class="itemErrorBorder(index, 'maxVideoLength')"
                            min="1"
                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                            :placeholder="trans('e.g., 30')"
                        />
                    <p v-if="!isWholeNumber(question.config.videoUploadOptions.maxVideoLength)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                    <p v-if="mediaLengthTooShort(question.config.videoUploadOptions.maxVideoLength)" class="mt-1 text-xs text-red-600">{{ trans('Maximum video length must be at least 1 second.') }}</p>
                      </div>
                      <div>
                        <label class="block text-sm font-medium text-gray-700">{{ trans('Max file size (MB, optional)') }}</label>
                        <input
                            type="number"
                            v-model.number="question.config.videoUploadOptions.maxFileSize"
                            step="any"
                            :class="itemErrorBorder(index, 'maxFileSize')"
                            min="1"
                            :max="maxFileSizeMb"
                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                            :placeholder="trans('e.g., 50')"
                        />
                        <p v-if="mediaFileSizeInvalid(question.config.videoUploadOptions.maxFileSize)" class="mt-1 text-xs text-red-600">{{ trans('A video upload maximum file size must be between 1 and :limit MB.').replace(':limit', maxFileSizeMb) }}</p>
                      </div>
                    </div>
                  </div>

                  <!-- File Upload Options. The app reads maxFileSize (MB) and
                       allowedFormats, which it matches against the file name's extension. -->
                  <div v-if="question.type === 'fileUpload'" class="space-y-3 p-4 bg-gray-50 rounded-lg border border-gray-200">
                    <h4 class="text-sm font-medium text-gray-900">{{ trans('File Upload Options') }}</h4>
                    <div>
                      <label :for="'file_max_size_' + index" class="block text-sm font-medium text-gray-700">{{ trans('Max file size (MB)') }} *</label>
                      <input
                          type="number"
                          :id="'file_max_size_' + index"
                          v-model.number="question.config.fileUploadOptions.maxFileSize"
                          :class="itemErrorBorder(index, 'maxFileSize')"
                          min="1"
                          :max="maxFileSizeMb"
                          class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-xs focus:ring-blue-500 focus:border-blue-500"
                          :placeholder="trans('e.g., 20')"
                      />
                      <p class="mt-1 text-xs text-gray-500">
                        {{ trans('From 1 to 50 MB. The app refuses a larger file before it is sent.') }}
                      </p>
                    </div>
                    <div :class="{'p-2 border rounded-md border-red-500!': itemErrorBorder(index, 'allowedFormats')}">
                      <span class="block text-sm font-medium text-gray-700">{{ trans('Allowed formats') }} *</span>
                      <div v-for="group in fileUploadFormats" :key="group.label" class="mt-2">
                        <p class="text-xs font-medium text-gray-500">{{ trans(group.label) }}</p>
                        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                          <label v-for="format in group.formats" :key="format" class="inline-flex items-center text-sm text-gray-700">
                            <input
                                type="checkbox"
                                :value="format"
                                v-model="question.config.fileUploadOptions.allowedFormats"
                                class="h-4 w-4 text-blue-500 focus:ring-blue-400 border-gray-300 rounded"
                            />
                            <span class="ml-1">{{ format }}</span>
                          </label>
                        </div>
                      </div>
                      <p class="mt-2 text-xs text-gray-500">
                        {{ trans('Only formats the server takes are listed. The app checks the extension of the file name, so tick both .jpg and .jpeg for JPEG files.') }}
                      </p>
                    </div>
                  </div>

                  <!-- Jump/Filter Options (radio and checkbox only) -->
                  <div v-if="question.type === 'radio' || question.type === 'checkbox'" class="space-y-3 p-4 bg-purple-50 rounded-lg border border-purple-200">
                    <div class="flex items-center">
                      <input
                          type="checkbox"
                          :id="'use-jump-' + index"
                          v-model="question.useJump"
                          :disabled="!question.useJump && maxJumpOver(index) < 1"
                          class="h-4 w-4 text-purple-600 focus:ring-purple-400 border-gray-300 rounded disabled:opacity-50"
                      />
                      <label :for="'use-jump-' + index" class="ml-2 block text-sm font-medium text-purple-900">
                        {{ trans('Use as a filter') }}
                      </label>
                    </div>
                    <p v-if="!question.useJump && maxJumpOver(index) < 1" :id="'jump-unavailable-' + index" class="ml-6 text-xs text-purple-700">
                      {{ trans('Only an item with at least two items after it can be used as a filter: a jump must leave at least one item after it.') }}
                    </p>

                    <!-- Conditional Jump Settings -->
                    <div v-if="question.useJump" class="ml-6 space-y-3">
                      <div>
                        <label class="block text-sm font-medium text-purple-900">{{ trans('Jump Condition (answer value)') }}</label>
                        <input
                            type="number"
                            v-model.number="question.jumpCondition"
                            :class="itemErrorBorder(index, 'jumpCondition')"
                            min="1"
                            step="1"
                            class="mt-1 block w-full px-3 py-2 border border-purple-300 rounded-md shadow-xs focus:ring-purple-500 focus:border-purple-500"
                            :placeholder="trans('e.g., 1')"
                        />
                        <p v-if="!isWholeNumber(question.jumpCondition)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                        <p class="mt-1 text-xs text-purple-700">
                          {{ trans('Enter the answering option number (shown to the left of each answering option) that triggers the jump.') }}
                        </p>
                      </div>

                      <div>
                        <label class="block text-sm font-medium text-purple-900">{{ trans('Jump Over (number of items)') }}</label>
                        <input
                            type="number"
                            v-model.number="question.jumpOver"
                            :class="itemErrorBorder(index, 'jumpOver')"
                            min="1"
                            :max="Math.max(maxJumpOver(index), 1)"
                            step="1"
                            class="mt-1 block w-full px-3 py-2 border border-purple-300 rounded-md shadow-xs focus:ring-purple-500 focus:border-purple-500"
                            :placeholder="trans('e.g., 1')"
                        />
                        <p v-if="!isWholeNumber(question.jumpOver)" class="mt-1 text-xs text-red-600">{{ trans('Enter a whole number.') }}</p>
                        <p v-if="jumpSkipsEverything(question, index)" :id="'jump-too-far-' + index" class="mt-1 text-xs text-red-600">{{ trans('A jump must leave at least one item after it.') }}</p>
                        <p class="mt-1 text-xs text-purple-700">
                          {{ trans('Number of items to skip when condition is met.') }}
                          <template v-if="maxJumpOver(index) >= 1">{{ trans('At most :max, so that at least one item remains after the jump.').replace(':max', maxJumpOver(index)) }}</template>
                        </p>
                      </div>
                    </div>
                  </div>
                  </div>
                </div>
              </div>

              <!-- Add Question Button (at bottom) -->
              <div class="mt-4">
                <button
                    type="button"
                    @click="addQuestion"
                    class="w-full inline-flex justify-center items-center px-4 py-3 border-2 border-dashed border-gray-300 text-sm font-medium rounded-lg text-gray-600 bg-gray-50 hover:bg-blue-50 hover:border-blue-300 hover:text-blue-600 transition-colors"
                >
                  <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                  </svg>
                  {{ trans('Add Item') }}
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Footer -->
        <div class="shrink-0 bg-gray-50 px-4 py-2 border-t border-gray-200">
          <!-- What still blocks the save, listed after a save attempt. -->
          <div v-if="saveAttempted && shownErrors.length" id="validation-errors" class="mb-2 p-2 max-h-32 overflow-y-auto bg-red-50 border border-red-200 rounded-md" role="alert">
            <p class="text-sm font-medium text-red-800">{{ trans('Please fix the following before saving:') }}</p>
            <ul class="mt-1 list-disc list-inside text-sm text-red-700">
              <li v-for="(error, errorIndex) in shownErrors" :key="errorIndex">{{ error }}</li>
            </ul>
          </div>
          <div class="flex justify-end space-x-3">
            <button
                type="button"
                @click="close"
                class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-50 focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
            >
              {{ trans('Cancel') }}
            </button>
            <button
                type="button"
                @click="save"
                :disabled="saving"
                class="inline-flex items-center px-4 py-2 text-sm font-medium text-white bg-blue-600 border border-transparent rounded-md hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
            >
              <svg v-if="saving" class="w-4 h-4 mr-2 animate-spin" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
              </svg>
              {{ isEditMode ? trans('Update Questionnaire') : trans('Create Questionnaire') }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import SchedulePreview from './SchedulePreview.vue';
import { emitter } from '../../emitter.js';

// The extensions a file upload question can allow. Must match
// MartFile::FILE_UPLOAD_EXTENSIONS, in the same order: the questionnaire routes
// refuse any other, and MartFileUploadTest uploads a real file of each. Left
// out: .svg, since an inline SVG can run script on our origin.
const FILE_UPLOAD_FORMATS = [
  { label: 'Images', formats: ['.jpg', '.jpeg', '.png', '.gif', '.webp', '.heic', '.heif'] },
  { label: 'Documents', formats: ['.pdf'] },
  { label: 'Video', formats: ['.mp4', '.mov', '.webm', '.3gp', '.avi'] },
  { label: 'Audio', formats: ['.mp3', '.m4a', '.ogg', '.flac', '.wav', '.aac'] },
];
const ALL_FILE_UPLOAD_FORMATS = FILE_UPLOAD_FORMATS.flatMap(group => group.formats);

// A format as the app matches it, like MartFile::normaliseFileFormat: "." plus
// the lowercased extension. Null for anything without an extension in it.
function normaliseFileFormat(format) {
  if (typeof format !== 'string') return null;
  const extension = format.trim().toLowerCase().replace(/^\.+/, '');

  return extension === '' ? null : `.${extension}`;
}

// An item's randomization choices. Saved as config.randomPositionWithinQuestionnaire
// or config.randomizationGroupId, never both.
const RANDOMIZATION_MODES = [
  { value: 'none', label: 'None' },
  { value: 'position', label: 'Randomize position' },
  { value: 'group', label: 'Randomization group' },
];

// MartFile::MAX_FILE_SIZE, the most the server takes.
const MAX_FILE_SIZE_MB = 50;

// The list key of a question without a uuid yet, so each question keeps its
// own card when questions move. Never sent to the server. Counts up, so it
// also tells the order new questions were added in.
let lastClientId = 0;
function newClientId() {
  lastClientId += 1;

  return lastClientId;
}

export default {
  name: 'AddEditQuestionnaireDialog',

  components: {
    SchedulePreview
  },

  props: {
    schedule: {
      type: Object,
      default: null
    },
    projectId: {
      type: Number,
      required: true
    },
    nextQuestionnaireId: {
      type: Number,
      required: true
    },
    allSchedules: {
      type: Array,
      default: () => []
    },
    // True once a participant has logged in: saved questionnaires keep their ID.
    questionnaireIdsLocked: {
      type: Boolean,
      default: false
    },
    // The project's minimum break between data donations in hours, or null.
    dataDonationBreak: {
      type: Number,
      default: null
    }
  },

  data() {
    return {
      // "Show answering options (disabled)" on text-only items is hidden for
      // now; the code stays so it can come back.
      showDisplaySelectionSetting: false,
      // Saved with a data donation questionnaire; '' = no break.
      dataDonationBreakHours: this.dataDonationBreak ?? '',
      saving: false,
      showFormula: false,
      saveAttempted: false,
      // questionKey()s of the items added since the last save attempt: their
      // errors show from the next attempt on, so a new item isn't red at once.
      uncheckedKeys: [],
      // questionKey()s of the items shown collapsed.
      collapsedKeys: [],
      fileUploadFormats: FILE_UPLOAD_FORMATS,
      randomizationModes: RANDOMIZATION_MODES,
      maxFileSizeMb: MAX_FILE_SIZE_MB,
      // Question keys in the order the dialog opened with.
      openedOrder: [],
      // The highest item ID when the dialog opened. With answers, new items
      // go above it: a lower one may belong to an item deleted since.
      openedHighestItemId: 0,
      formData: {
        questionnaire_id: this.nextQuestionnaireId,
        name: '',
        introductory_text: '',
        type: 'single',
        start_date_time: { date: '', time: '09:00' },
        end_date_time: { date: '', time: '21:00' },
        start_on_first_login: false,
        start_hours_after_login: 0,
        use_dynamic_end_date: false,
        use_show_after_repeating: false,
        show_after_repeating_quest_id: null,
        show_after_amount: 1,
        show_progress_bar: true,
        show_notifications: true,
        notification_text: '',
        is_ios_data_donation: false,
        is_android_data_donation: false,
        daily_interval_duration: 4,
        min_break_between: 30,
        max_daily_submits: null,
        max_total_submits: null,
        daily_start_time: '09:00',
        daily_end_time: '21:00',
        quest_available_at: 'randomTimeWithinInterval',
        questions: []
      }
    };
  },

  computed: {
    isEditMode() {
      return this.schedule !== null;
    },

    // A saved questionnaire keeps its ID once participants have logged in; a
    // new one still picks any free ID.
    questionnaireIdLocked() {
      return this.isEditMode && this.questionnaireIdsLocked;
    },

    // MartSchedule::MAX_QUESTIONNAIRE_ID: scaleId must stay a 32-bit integer.
    maxQuestionnaireId() {
      return 2147483;
    },

    // Once a questionnaire has answers its saved items keep their IDs: the
    // app files answers under them. The server refuses a changed ID too.
    idsLocked() {
      return this.isEditMode && !!this.schedule.has_entries;
    },

    // The questions in the order they'd have without any move: as opened,
    // then the new ones in the order they were added, always at the end.
    unmovedQuestions() {
      const rank = question => {
        const opened = this.openedOrder.indexOf(this.questionKey(question));
        return opened !== -1 ? opened : this.openedOrder.length + (question.clientId || 0);
      };

      return [...this.formData.questions].sort((a, b) => rank(a) - rank(b));
    },

    // Whether a move changed which questions a jump skips: the app counts
    // the items to skip by position. Their order among themselves doesn't
    // matter, all of them are skipped.
    jumpMovedOver() {
      const questions = this.formData.questions;
      const unmoved = this.unmovedQuestions;

      return questions.some((question, index) => {
        if (!this.savesJump(question)) return false;

        const count = Number(question.jumpOver) || 0;
        const unmovedIndex = unmoved.indexOf(question);
        const skipped = questions.slice(index + 1, index + 1 + count);
        const skippedUnmoved = unmoved.slice(unmovedIndex + 1, unmovedIndex + 1 + count);

        return skipped.length !== skippedUnmoved.length || skipped.some(item => !skippedUnmoved.includes(item));
      });
    },

    // Whether a move split a randomization group that was together: the
    // app shuffles consecutive items with the same group number.
    groupMovedApart() {
      const splitUnmoved = this.splitRandomizationGroups(this.unmovedQuestions);

      return this.splitRandomizationGroups(this.formData.questions).some(group => !splitUnmoved.includes(group));
    },

    repeatingQuestionnaires() {
      // Filter to only repeating questionnaires, excluding the current one if editing
      return this.allSchedules.filter(s => {
        if (s.type !== 'repeating') return false;
        // Exclude current schedule if we're editing it (can't reference itself)
        if (this.isEditMode && s.id === this.schedule.id) return false;
        return true;
      });
    },

    // A single questionnaire shown after a repeating one: it has no start
    // date or login start of its own.
    showsAfterRepeating() {
      return this.formData.type === 'single' &&
          this.dataDonationType === 'none' &&
          this.repeatingQuestionnaires.length > 0 &&
          !!this.formData.use_show_after_repeating;
    },

    // What blocks the save, one message each. Listed under the form after a
    // save attempt.
    validationErrors() {
      return [...new Set(this.validationIssues().map(issue => issue.message))];
    },

    // What the form shows as blocking the save: everything except the items
    // added since the last save attempt.
    shownIssues() {
      const unchecked = this.uncheckedKeys || [];
      return this.validationIssues().filter(issue => !unchecked.includes(issue.questionKey));
    },

    shownErrors() {
      return [...new Set(this.shownIssues.map(issue => issue.message))];
    },

    // The first shown message for each field that blocks the save.
    fieldErrors() {
      const errors = {};
      for (const issue of this.shownIssues) {
        if (!(issue.field in errors)) errors[issue.field] = issue.message;
      }

      return errors;
    },

    isValid() {
      return this.validationErrors.length === 0;
    },

    calculatedDurationDays() {
      // Calculate duration in days from max_total_submits and max_daily_submits
      if (this.formData.max_total_submits && this.formData.max_daily_submits) {
        return Math.ceil(this.formData.max_total_submits / this.formData.max_daily_submits);
      }
      return null;
    },

    calculatedEndDate() {
      // Auto-calculate end date when checkbox is enabled and max_total_submits is provided
      if (
        this.formData.type === 'repeating' &&
        this.formData.use_dynamic_end_date &&
        this.formData.max_total_submits &&
        this.formData.max_daily_submits
      ) {
        const durationDays = this.calculatedDurationDays;

        // If start_on_first_login is true, we can't calculate exact date but can show duration
        if (this.formData.start_on_first_login) {
          return `+${durationDays} ${this.trans('days from login')}`;
        }

        // If we have a start date, calculate the exact end date
        if (this.formData.start_date_time.date) {
          const startDate = new Date(this.formData.start_date_time.date);
          const endDate = new Date(startDate);
          endDate.setDate(startDate.getDate() + durationDays);

          // Format as YYYY-MM-DD
          const formatted = endDate.toISOString().split('T')[0];

          // Auto-update the end_date_time.date field
          this.formData.end_date_time.date = formatted;

          return formatted;
        }
      }
      return null;
    },

    formatStartDateTime() {
      // Format start date and time for formula display
      const date = this.formData.start_date_time.date;
      const time = this.formData.start_date_time.time;
      if (!date) return '?';
      if (time) {
        return `${date} ${time}`;
      }
      return date;
    },

    calculatedEndDateTime() {
      // Return end date with time for formula display
      if (!this.calculatedEndDate) return null;

      // If it's a relative date (starts with +), just return as-is
      if (typeof this.calculatedEndDate === 'string' && this.calculatedEndDate.startsWith('+')) {
        return this.calculatedEndDate;
      }

      // Include time if start time is set (end time same as start time)
      const time = this.formData.start_date_time.time;
      if (time) {
        // Auto-set end time to match start time
        this.formData.end_date_time.time = time;
        return `${this.calculatedEndDate} ${time}`;
      }
      return this.calculatedEndDate;
    },

    numberOfIntervals() {
      // Calculate number of intervals based on daily window and interval duration
      if (
        this.formData.type === 'repeating' &&
        this.formData.daily_start_time &&
        this.formData.daily_end_time &&
        this.formData.daily_interval_duration > 0
      ) {
        const start = this.formData.daily_start_time.split(':').map(Number);
        const end = this.formData.daily_end_time.split(':').map(Number);

        const startMinutes = start[0] * 60 + start[1];
        const endMinutes = end[0] * 60 + end[1];

        const totalMinutes = endMinutes - startMinutes;
        const intervalMinutes = this.formData.daily_interval_duration * 60;

        return Math.floor(totalMinutes / intervalMinutes);
      }
      return 0;
    },

    dataDonationType: {
      get() {
        if (this.formData.is_ios_data_donation) return 'ios';
        if (this.formData.is_android_data_donation) return 'android';
        return 'none';
      },
      set(value) {
        this.formData.is_ios_data_donation = value === 'ios';
        this.formData.is_android_data_donation = value === 'android';
      }
    }
  },

  watch: {
    numberOfIntervals(newValue) {
      // Auto-set max_daily_submits when interval count changes (only for repeating questionnaires)
      if (this.formData.type === 'repeating' && newValue > 0) {
        // Auto-set if empty, exceeds new max, or was the old default
        if (!this.formData.max_daily_submits || this.formData.max_daily_submits > newValue || this.formData.max_daily_submits === 6) {
          this.formData.max_daily_submits = newValue;
        }
      }
    }
  },

  mounted() {
    if (this.isEditMode) {
      this.formData.introductory_text = this.schedule.introductory_text || '';
      this.loadScheduleData();
    }
    this.openedOrder = this.formData.questions.map(question => this.questionKey(question));
    this.openedHighestItemId = Math.max(0, ...this.formData.questions.map(question => Number(question.itemId) || 0));
  },

  methods: {
    trans(key) {
      if (typeof window.trans === 'undefined' || typeof window.trans[key] === 'undefined') {
        return key;
      }
      return window.trans[key] === "" ? key : window.trans[key];
    },

    setTypeRepeating() {
      this.formData.type = 'repeating';
      // Reset data donation since it's only for single questionnaires
      this.formData.is_ios_data_donation = false;
      this.formData.is_android_data_donation = false;
    },

    loadScheduleData() {
      // Load questions from schedule with UUID-based structure
      this.formData.questions = (this.schedule.questions || []).map(q => {
        // Extract config values
        const config = q.config || {};
        const timer = config.timer || {};
        const jump = config.jump || {};

        return {
          uuid: q.uuid,  // Include UUID for updates
          itemId: q.item_id ?? null,
          // The list key of a question without a uuid; not sent.
          clientId: q.uuid ? null : newClientId(),
          text: q.text || '',
          imageUrl: q.image_url || '',
          videoUrl: q.video_url || '',
          // Unlike the image and video URLs, the poster lives in config.
          posterUrl: config.posterUrl || '',
          type: this.mapBackendTypeToFormType(q.type) || '',
          mandatory: q.is_mandatory !== undefined ? q.is_mandatory : true,
          // These live in config, same as includeOtherOption below. They used
          // to be read off q.*, where they have never existed, so every reopen
          // silently reset them.
          randomizationGroupId: config.randomizationGroupId || null,
          randomizeAnswers: config.randomizeAnswers || false,
          randomPositionWithinQuestionnaire: !!config.randomPositionWithinQuestionnaire,
          // The radio's choice; not sent.
          randomizationMode: this.randomizationModeOf({
            randomizationGroupId: config.randomizationGroupId,
            randomPositionWithinQuestionnaire: config.randomPositionWithinQuestionnaire,
          }),
          includeOtherOption: config.includeOtherOption || false,
          otherOptionLabel: config.otherOptionLabel || '',
          otherTextType: config.otherTextType || 'text',
          // A display item's disabled options: 'radio', 'checkbox', or '' for none.
          displaySelection: config.displaySelection || '',
          itemGroup: config.itemGroup || null,
          useTimer: !!timer.time,
          timerSeconds: timer.time || 30,
          showCountdown: timer.showCountdown !== undefined ? timer.showCountdown : true,
          useJump: !!(jump.jumpCondition !== undefined || jump.jumpOver !== undefined),
          // Convert jumpCondition from 0-based (config) to 1-based (UI)
          jumpCondition: jump.jumpCondition !== undefined ? parseInt(jump.jumpCondition) + 1 : 1,
          jumpOver: jump.jumpOver !== undefined ? jump.jumpOver : 1,
          placeholder: config.placeholder || '',
          // A choice default is saved as the option's key. The form holds the
          // option's text, so it can't drift when options are added or removed.
          // A slider's labels can be blank or repeat, so its form keeps the key.
          defaultValue: q.type !== 'range values' && config.options
              ? config.options[config.defaultValue] ?? ''
              : config.defaultValue ?? '',
          // A slider's blank label is stored as null (Laravel turns '' into null).
          answers: (config.options || []).map(a => a ?? ''),
          config: {
            minValue: config.min || 0,
            maxValue: config.max || 10,
            steps: config.step || 1,
            maxDigits: config.maxDigits || null,
            // Upload options — read each nested block from the saved config
            // if present, fall back to neutral defaults otherwise. Keeps
            // these objects defined so v-model bindings work even when the
            // researcher switches type to an upload variant after loading.
            photoUploadOptions: {
              // Same default as ScaleResource: gallery on unless saved off.
              allowFileSelection: config.photoUploadOptions?.allowFileSelection ?? true,
              allowEditing: config.photoUploadOptions?.allowEditing || false,
              quality: config.photoUploadOptions?.quality ?? null,
            },
            audioUploadOptions: {
              allowFileSelection: config.audioUploadOptions?.allowFileSelection || false,
              maxFileSize: config.audioUploadOptions?.maxFileSize ?? null,
              maxAudioLength: config.audioUploadOptions?.maxAudioLength ?? null,
            },
            videoUploadOptions: {
              allowFileSelection: config.videoUploadOptions?.allowFileSelection || false,
              maxFileSize: config.videoUploadOptions?.maxFileSize ?? null,
              maxVideoLength: config.videoUploadOptions?.maxVideoLength ?? null,
            },
            fileUploadOptions: config.fileUploadOptions
              ? this.loadedFileUploadOptions(config.fileUploadOptions)
              : this.defaultFileUploadOptions(),
          }
        };
      });

      // Rows from before stored IDs come without one: number them after the rest.
      let nextItemId = Math.max(0, ...this.formData.questions.map(question => question.itemId || 0)) + 1;
      this.formData.questions.filter(question => question.itemId === null).forEach(question => {
        question.itemId = nextItemId++;
      });

      // Load basic schedule info
      if (this.schedule.name) {
        this.formData.name = this.schedule.name;
      }
      if (this.schedule.questionnaire_id) {
        this.formData.questionnaire_id = this.schedule.questionnaire_id;
      }
      if (this.schedule.type) {
        this.formData.type = this.schedule.type;
      }

      // Load timing configuration
      if (this.schedule.timing_config) {
        const timing = this.schedule.timing_config;

        // Load date/time settings
        if (timing.start_date_time) {
          this.formData.start_date_time = {
            date: timing.start_date_time.date || '',
            time: timing.start_date_time.time || '09:00'
          };
        }

        if (timing.end_date_time) {
          this.formData.end_date_time = {
            date: timing.end_date_time.date || '',
            time: timing.end_date_time.time || '21:00'
          };
        }

        // Load repeating schedule settings
        if (timing.daily_interval_duration !== undefined) {
          this.formData.daily_interval_duration = timing.daily_interval_duration;
        }

        if (timing.min_break_between !== undefined) {
          this.formData.min_break_between = timing.min_break_between;
        }

        if (timing.max_daily_submits !== undefined) {
          this.formData.max_daily_submits = timing.max_daily_submits;
        }

        if (timing.max_total_submits !== undefined) {
          this.formData.max_total_submits = timing.max_total_submits;
        }

        if (timing.daily_start_time) {
          this.formData.daily_start_time = timing.daily_start_time;
        }

        if (timing.daily_end_time) {
          this.formData.daily_end_time = timing.daily_end_time;
        }

        if (timing.quest_available_at) {
          this.formData.quest_available_at = timing.quest_available_at;
        }

        // Load start_on_first_login flag and hours delay
        if (timing.start_on_first_login !== undefined) {
          this.formData.start_on_first_login = timing.start_on_first_login;
        }
        if (timing.start_hours_after_login !== undefined) {
          this.formData.start_hours_after_login = timing.start_hours_after_login;
        }

        // Load use_dynamic_end_date flag
        if (timing.use_dynamic_end_date !== undefined) {
          this.formData.use_dynamic_end_date = timing.use_dynamic_end_date;
        }

        // Load show_after_repeating settings (for single questionnaires)
        if (timing.show_after_repeating) {
          this.formData.use_show_after_repeating = true;
          this.formData.show_after_repeating_quest_id = timing.show_after_repeating.repeatingQuestId || null;
          this.formData.show_after_amount = timing.show_after_repeating.showAfterAmount || 1;
        }
      }

      // Load notification configuration
      if (this.schedule.notification_config) {
        const notif = this.schedule.notification_config;

        if (notif.show_progress_bar !== undefined) {
          this.formData.show_progress_bar = notif.show_progress_bar;
        }

        if (notif.show_notifications !== undefined) {
          this.formData.show_notifications = notif.show_notifications;
        }

        if (notif.notification_text) {
          this.formData.notification_text = notif.notification_text;
        }
      }

      // Load data donation settings (mutually exclusive)
      if (this.schedule.is_ios_data_donation) {
        this.formData.is_ios_data_donation = true;
        this.formData.is_android_data_donation = false;
      } else if (this.schedule.is_android_data_donation) {
        this.formData.is_ios_data_donation = false;
        this.formData.is_android_data_donation = true;
      }
    },

    // Map backend/DB types to form types.
    // DB stores: number, range, range values, text, textarea, one choice,
    //            multiple choice, display, photo, audio, video, file.
    // Form uses: number, range, rangeValues, text, textarea, radio, checkbox,
    //            display, photoUpload, audioUpload, videoUpload, fileUpload
    //            (form values match the mobile API contract).
    mapBackendTypeToFormType(backendType) {
      const mapping = {
        'text': 'text',
        'textarea': 'textarea',
        'number': 'number',
        'range': 'range',
        'range values': 'rangeValues',
        'one choice': 'radio',
        'multiple choice': 'checkbox',
        'display': 'display',
        'photo': 'photoUpload',
        'audio': 'audioUpload',
        'video': 'videoUpload',
        'file': 'fileUpload',
      };
      return mapping[backendType] || 'text';
    },

    // Map form types to backend/DB types.
    // DB stores: number, range, range values, text, textarea, one choice,
    //            multiple choice, display, photo, audio, video, file.
    // Mobile API expects the form values verbatim (e.g. `photoUpload` for a photo
    // question); the mapping below is just the storage half of the round-trip.
    mapFormTypeToBackendType(formType) {
      const mapping = {
        'text': 'text',
        'textarea': 'textarea',
        'number': 'number',
        'range': 'range',
        'rangeValues': 'range values',
        'radio': 'one choice',
        'checkbox': 'multiple choice',
        'display': 'display',
        'photoUpload': 'photo',
        'audioUpload': 'audio',
        'videoUpload': 'video',
        'fileUpload': 'file',
      };
      return mapping[formType] || 'text';
    },

    addQuestion() {
      const clientId = newClientId();
      if (this.saveAttempted) {
        this.uncheckedKeys.push(clientId);
      }
      this.formData.questions.push({
        itemId: this.nextItemId(),
        // The list key until the question is saved; not sent.
        clientId,
        text: '',
        imageUrl: '',
        videoUrl: '',
        posterUrl: '',
        type: '',
        mandatory: false,
        randomizationGroupId: null,
        randomizeAnswers: false,
        randomPositionWithinQuestionnaire: false,
        randomizationMode: 'none',
        includeOtherOption: false,
        otherOptionLabel: '',
        otherTextType: 'text',
        displaySelection: '',
        itemGroup: null,
        useTimer: false,
        timerSeconds: 30,
        showCountdown: true,
        useJump: false,
        jumpCondition: '',
        jumpOver: 1,
        placeholder: '',
        defaultValue: '',
        answers: [],
        config: {
          minValue: 0,
          maxValue: 10,
          steps: 1,
          maxDigits: null,
          // Upload-options blocks initialized so v-model bindings have a
          // reactive target whichever upload type the user picks. Field
          // sets come straight from martTypes.ts (photo: allowFileSelection
          // / allowEditing / quality; audio: maxFileSize / maxAudioLength /
          // allowFileSelection; video: allowFileSelection / maxVideoLength
          // / maxFileSize). All fields are optional per the TS contract.
          photoUploadOptions: {
            allowFileSelection: true,
            allowEditing: false,
            quality: null,
          },
          audioUploadOptions: {
            allowFileSelection: false,
            maxFileSize: null,
            maxAudioLength: null,
          },
          videoUploadOptions: {
            allowFileSelection: false,
            maxFileSize: null,
            maxVideoLength: null,
          },
          fileUploadOptions: this.defaultFileUploadOptions(),
        }
      });
    },

    // A new file upload question takes every format the server takes, up
    // to 20 MB: Directus project 1's size, and the upload body is base64,
    // about 1.37 times the file.
    defaultFileUploadOptions() {
      return { maxFileSize: 20, allowedFormats: [...ALL_FILE_UPLOAD_FORMATS] };
    },

    // Saved options in the form's terms. The server also takes a size saved
    // as text and formats in another spelling, such as "PDF", so the size
    // becomes a number and each format is written the way the list writes it.
    loadedFileUploadOptions(options) {
      const size = options.maxFileSize;
      const isNumericText = typeof size === 'string' && size.trim() !== '' && !Number.isNaN(Number(size));
      const formats = (options.allowedFormats || []).map(normaliseFileFormat).filter(format => format !== null);

      return {
        maxFileSize: isNumericText ? Number(size) : size ?? '',
        allowedFormats: [...new Set(formats)],
      };
    },

    // The offered formats among these, in the list's order. Any other
    // (such as .svg) is dropped: the server refuses it.
    offeredFileFormats(formats) {
      return ALL_FILE_UPLOAD_FORMATS.filter(format => (formats || []).includes(format));
    },

    // Audio and video limits are optional: an empty one is left out.
    savedMediaUploadOptions(options, lengthKey) {
      const saved = { allowFileSelection: !!options.allowFileSelection };
      for (const key of ['maxFileSize', lengthKey]) {
        if (!this.isBlank(options[key])) saved[key] = Number(options[key]);
      }

      return saved;
    },

    mediaFileSizeInvalid(size) {
      return !this.isBlank(size) && !(Number(size) >= 1 && Number(size) <= MAX_FILE_SIZE_MB);
    },

    // A length that isn't a whole number has its own message.
    mediaLengthTooShort(length) {
      return !this.isBlank(length) && this.isWholeNumber(length) && Number(length) < 1;
    },

    // Without a size and a format the app takes any file. When the server
    // refuses it, the app stops the whole submit with a message that is
    // usually off screen.
    fileUploadSizeMissing(question) {
      const size = question.config?.fileUploadOptions?.maxFileSize;

      return typeof size !== 'number' || size < 1 || size > MAX_FILE_SIZE_MB;
    },

    fileUploadFormatsMissing(question) {
      return this.offeredFileFormats(question.config?.fileUploadOptions?.allowedFormats).length === 0;
    },

    removeQuestion(index) {
      this.formData.questions.splice(index, 1);
    },

    // The uuid of a saved question, the client-side id of a new one.
    isCollapsed(question) {
      return this.collapsedKeys.includes(this.questionKey(question));
    },

    toggleCollapsed(question) {
      const key = this.questionKey(question);
      this.collapsedKeys = this.isCollapsed(question)
        ? this.collapsedKeys.filter(k => k !== key)
        : [...this.collapsedKeys, key];
    },

    collapseAll() {
      this.collapsedKeys = this.formData.questions.map(question => this.questionKey(question));
    },

    expandAll() {
      this.collapsedKeys = [];
    },

    // The item text without HTML, for the header of a collapsed item.
    itemPreview(question) {
      const text = new DOMParser().parseFromString(question.text || '', 'text/html').body.textContent.trim();
      return text || this.trans('(no text)');
    },

    questionKey(question) {
      return question.uuid || question.clientId;
    },

    // The highest item ID in the list + 1; with answers, also above the
    // highest one the questionnaire had when it opened.
    nextItemId() {
      const floor = this.idsLocked ? this.openedHighestItemId : 0;
      return Math.max(floor, ...this.formData.questions.map(question => Number(question.itemId) || 0)) + 1;
    },

    // A saved item's ID once the questionnaire has answers.
    itemIdLocked(question) {
      return this.idsLocked && !!question.uuid;
    },

    reassignItemIds() {
      if (this.idsLocked) return;
      this.formData.questions.forEach((question, index) => {
        question.itemId = index + 1;
      });
    },

    // Swaps the question with its neighbour above (-1) or below (1).
    moveQuestion(index, direction) {
      if (!this.canMoveQuestion(index, direction)) return;

      const questions = this.formData.questions;
      const [question] = questions.splice(index, 1);
      questions.splice(index + direction, 0, question);
    },

    // Never past either end. Moving keeps the item ID, so it is always allowed.
    canMoveQuestion(index, direction) {
      const target = index + direction;
      return target >= 0 && target < this.formData.questions.length;
    },

    // Whether save() sends a jump for this question.
    savesJump(question) {
      return !!question.useJump && (question.type === 'radio' || question.type === 'checkbox');
    },

    // The most items the jump of the item at this place may skip: at least
    // one item must remain after it, or the app shows an empty page.
    maxJumpOver(index) {
      return this.formData.questions.length - index - 2;
    },

    // Whether the jump of the item at this place skips every remaining item.
    jumpSkipsEverything(question, index) {
      const count = question.jumpOver;
      if (!this.savesJump(question) || count === '' || count === null || count === undefined || !this.isWholeNumber(count)) {
        return false;
      }

      return Number(count) > this.maxJumpOver(index);
    },

    // The randomization groups whose questions are not next to each other.
    splitRandomizationGroups(questions) {
      const places = {};
      questions.forEach((question, index) => {
        if (!question.randomizationGroupId) return;

        const group = String(question.randomizationGroupId);
        if (!places[group]) places[group] = [];
        places[group].push(index);
      });

      return Object.keys(places).filter(group => {
        const indexes = places[group];
        return indexes[indexes.length - 1] - indexes[0] + 1 !== indexes.length;
      });
    },

    addOption(questionIndex) {
      if (!this.formData.questions[questionIndex].answers) {
        this.formData.questions[questionIndex].answers = [];
      }
      this.formData.questions[questionIndex].answers.push('');
    },

    removeOption(questionIndex, optionIndex) {
      const question = this.formData.questions[questionIndex];
      const answers = question.answers;
      if (answers.length > 1) {
        answers.splice(optionIndex, 1);

        // A slider's default is a position, so it follows its step.
        if (question.type === 'rangeValues' && question.defaultValue !== '') {
          if (question.defaultValue === optionIndex) {
            question.defaultValue = '';
          } else if (question.defaultValue > optionIndex) {
            question.defaultValue -= 1;
          }
        }
      }
    },

    hasDefaultValue(type) {
      return ['range', 'rangeValues', 'number', 'radio', 'checkbox', 'text', 'textarea'].includes(type);
    },

    // Types whose answers come from a list the researcher writes. Their
    // default is saved as the key of an option. Jumps are radio/checkbox only.
    hasOptions(type) {
      return ['radio', 'checkbox', 'rangeValues'].includes(type);
    },

    // A display item can show a choice's options, disabled. It keeps its
    // type, has no default, jump or randomize, and is never answered.
    showsDisabledOptions(question) {
      return question.type === 'display' && !!question.displaySelection;
    },

    // Whether the question has an options list to fill in.
    showsOptions(question) {
      return this.hasOptions(question.type) || this.showsDisabledOptions(question);
    },

    // Blank choice options are dropped on save; a slider keeps a blank label
    // as a step.
    optionCount(question) {
      const answers = question.answers || [];
      return question.type === 'rangeValues' ? answers.length : answers.filter(a => a.trim()).length;
    },

    async save() {
      this.saveAttempted = true;
      this.uncheckedKeys = [];
      if (!this.isValid) {
        // A collapsed item would hide what blocks the save.
        this.collapsedKeys = this.collapsedKeys.filter(key =>
          !this.formData.questions.some((question, index) => this.questionKey(question) === key && this.hasQuestionError(index)));
        return;
      }

      this.saving = true;

      try {
        // Convert questions to backend format
        const processedQuestions = this.formData.questions.map(q => {
          const backendType = this.mapFormTypeToBackendType(q.type);
          const config = {};

          // Add type-specific config
          if (q.type === 'range') {
            config.min = q.config.minValue;
            config.max = q.config.maxValue;
            config.step = q.config.steps;
          } else if (q.type === 'number') {
            config.min = q.config.minValue;
            config.max = q.config.maxValue;
            if (q.config.maxDigits) {
              config.maxDigits = q.config.maxDigits;
            }
          } else if (q.type === 'rangeValues') {
            // Labels only: no "Other" option, no jump. Every label is a step
            // on the slider, so a blank one stays, as empty text.
            config.options = q.answers.map(a => (a.trim() ? a : ''));
          } else if (q.type === 'radio' || q.type === 'checkbox' || this.showsDisabledOptions(q)) {
            // A display item's options are a choice's, shown disabled.
            if (q.type === 'display') {
              config.displaySelection = q.displaySelection;
            }
            config.options = q.answers.filter(a => a.trim());
            // Include "Other" text field option flag and custom label
            if (q.includeOtherOption) {
              config.includeOtherOption = true;
              config.otherTextType = q.otherTextType;
              if (q.otherOptionLabel) {
                config.otherOptionLabel = q.otherOptionLabel;
              }
            }
          } else if (q.type === 'text' || q.type === 'textarea') {
            // Add placeholder for text/textarea types
            if (q.placeholder) {
              config.placeholder = q.placeholder;
            }
          } else if (q.type === 'photoUpload') {
            // Pass the options block through as nested config. Field set
            // matches martTypes.ts; the API resource (ScaleResource) reads
            // `config.photoUploadOptions` and emits it under
            // `scaleOptions.photoUploadOptions` per the contract.
            config.photoUploadOptions = {
              allowFileSelection: !!q.config.photoUploadOptions.allowFileSelection,
              allowEditing: !!q.config.photoUploadOptions.allowEditing,
              quality: q.config.photoUploadOptions.quality ?? null,
            };
          } else if (q.type === 'audioUpload') {
            config.audioUploadOptions = this.savedMediaUploadOptions(q.config.audioUploadOptions, 'maxAudioLength');
          } else if (q.type === 'videoUpload') {
            config.videoUploadOptions = this.savedMediaUploadOptions(q.config.videoUploadOptions, 'maxVideoLength');
          } else if (q.type === 'fileUpload') {
            // ScaleResource sends both as fileUploadOptions, without the
            // fileType from martTypes.ts, which the app never reads.
            config.fileUploadOptions = {
              maxFileSize: q.config.fileUploadOptions.maxFileSize,
              allowedFormats: this.offeredFileFormats(q.config.fileUploadOptions.allowedFormats),
            };
          }

          if (this.hasDefaultValue(q.type)) {
            // The form holds a choice default as its text and a slider's as
            // its position, which is already the key.
            const isChoice = q.type === 'radio' || q.type === 'checkbox';
            const defaultValue = isChoice ? config.options.indexOf(q.defaultValue) : q.defaultValue;
            if (defaultValue !== '' && defaultValue !== -1 && defaultValue !== undefined) {
              config.defaultValue = defaultValue;
            }
          }

          // Add timer config if enabled. A plain display item has no scale,
          // so its timer would never reach the app.
          if (q.useTimer && (q.type !== 'display' || this.showsDisabledOptions(q))) {
            config.timer = {
              time: q.timerSeconds,
              showCountdown: q.showCountdown
            };
          }

          // Add jump config if enabled (only for radio/checkbox)
          // Convert jumpCondition from 1-based (UI) to 0-based (config)
          if (q.useJump && (q.type === 'radio' || q.type === 'checkbox')) {
            config.jump = {
              jumpCondition: String(q.jumpCondition - 1),
              jumpOver: q.jumpOver
            };
          }

          // Item-level options belong in config. Sent as siblings they were
          // dropped by the validator, which only allows text/image_url/
          // video_url/type/mandatory/config.
          if (q.randomizationMode === 'group' && q.randomizationGroupId) {
            config.randomizationGroupId = q.randomizationGroupId;
          }
          // Only radio and checkbox have the checkbox, and the app only
          // shuffles their options.
          if (q.randomizeAnswers && (q.type === 'radio' || q.type === 'checkbox')) {
            config.randomizeAnswers = true;
          }
          if (q.randomizationMode === 'position') {
            config.randomPositionWithinQuestionnaire = true;
          }
          if (q.itemGroup) {
            config.itemGroup = String(q.itemGroup);
          }
          // The app shows the poster on the video, so it goes with it. Trimmed
          // because the server turns a blank video URL into null.
          if (q.videoUrl?.trim() && q.posterUrl?.trim()) {
            config.posterUrl = q.posterUrl;
          }

          // No noValueAllowed here: `mandatory` already carries it and lands in
          // is_mandatory. The API derives the inverse on the way out.
          // A display item is never mandatory: the app never answers one, and
          // its checkbox is hidden, so a row saved as mandatory can't be fixed
          // by hand.
          const questionData = {
            text: q.text,
            image_url: q.imageUrl || null,
            video_url: q.videoUrl || null,
            type: backendType,
            mandatory: q.type === 'display' ? false : q.mandatory,
            config: config,
            item_id: q.itemId,
          };

          // Include UUID for updates
          if (this.isEditMode && q.uuid) {
            questionData.uuid = q.uuid;
          }

          return questionData;
        });

        // Build show_after_repeating object if enabled
        const showAfterRepeating = this.formData.use_show_after_repeating && this.formData.show_after_repeating_quest_id
          ? {
              repeatingQuestId: this.formData.show_after_repeating_quest_id,
              showAfterAmount: this.formData.show_after_amount || 1
            }
          : null;

        // Build payload without UI-only fields
        const { use_show_after_repeating, show_after_repeating_quest_id, show_after_amount, ...formDataWithoutUiFields } = this.formData;
        const payload = {
          ...formDataWithoutUiFields,
          show_after_repeating: showAfterRepeating,
          questions: processedQuestions
        };

        // The app always shows the progress bar for a data donation
        // questionnaire and sends no notifications for it, so that's what is
        // saved. The form keeps its values, which come back if the type is
        // switched back.
        if (this.formData.is_ios_data_donation || this.formData.is_android_data_donation) {
          payload.show_progress_bar = true;
          payload.show_notifications = false;
          payload.data_donation_break = this.dataDonationBreakHours === '' ? null : this.dataDonationBreakHours;
        }

        if (this.isEditMode) {
          // Update questions, settings, and introductory text
          await window.axios.put(`/questionnaires/${this.schedule.id}/questions`, payload);
        } else {
          // Create new questionnaire
          await window.axios.post(`/projects/${this.projectId}/questionnaires`, payload);
        }

        this.$emit('saved');
      } catch (error) {
        console.error('Error saving questionnaire:', error);
        let errorMessage = this.trans('Failed to save questionnaire');

        if (error.response?.data?.errors) {
          const errors = Object.values(error.response.data.errors).flat();
          errorMessage = errors.join(', ');
        } else if (error.response?.data?.message) {
          errorMessage = error.response.data.message;
        }

        emitter.emit('show-snackbar', errorMessage);
      } finally {
        this.saving = false;
      }
    },

    // What blocks the save, as {field, message}. The field names the input
    // that turns red, the message goes in the list under the form. A method,
    // so specs can call it on a plain object.
    validationIssues() {
      const issues = [];
      const add = (field, message) => issues.push({ field, message });
      const wholeNumber = (field, label) => {
        if (!this.isWholeNumber(this.formData[field])) {
          add(field, `${this.trans(label)}: ${this.trans('Enter a whole number.')}`);
        }
      };

      if (!this.isEditMode && !this.formData.name) {
        add('name', this.trans('Enter a questionnaire name.'));
      }

      const questionnaireId = this.formData.questionnaire_id;
      if (!Number.isInteger(questionnaireId) || questionnaireId < 1 || questionnaireId > 2147483) {
        add('questionnaire_id', this.trans('A questionnaire ID must be a whole number from 1 to 2147483.'));
      } else if ((this.allSchedules || []).some(other => other.id !== this.schedule?.id && Number(other.questionnaire_id) === questionnaireId)) {
        add('questionnaire_id', this.trans('Another questionnaire in this project already has this ID.'));
      }

      if (this.showsAfterRepeating) {
        if (!this.formData.show_after_repeating_quest_id) {
          add('show_after_repeating_quest_id', this.trans('Select the repeating questionnaire to show this one after.'));
        }
        wholeNumber('show_after_amount', 'Minimum completions required');
      } else if (this.dataDonationType === 'none') {
        // A data donation questionnaire hides the date fields, and the
        // server never sends its start date to the app, so it needs none.
        if (this.formData.start_on_first_login) {
          wholeNumber('start_hours_after_login', 'Delay after login (hours)');
        } else if (!this.isEditMode && !this.formData.start_date_time.date) {
          add('start_date', this.trans('Enter a start date, or start after the participant logs in.'));
        }
      }

      const donationBreak = this.dataDonationBreakHours;
      if ((this.formData.is_ios_data_donation || this.formData.is_android_data_donation) &&
          donationBreak !== '' && donationBreak !== null && donationBreak !== undefined &&
          !(Number.isFinite(donationBreak) && donationBreak >= 0)) {
        add('data_donation_break', this.trans('The break must be a number of hours, 0 or more.'));
      }

      if (this.formData.type === 'repeating') {
        if (!this.isEditMode && !this.formData.use_dynamic_end_date && !this.formData.end_date_time.date) {
          add('end_date', this.trans('Enter an end date.'));
        }
        wholeNumber('daily_interval_duration', 'Interval duration (hours)');
        wholeNumber('min_break_between', 'Minimum Break Between Questionnaires (minutes)');
        wholeNumber('max_daily_submits', 'Maximum Submissions per Day');
        wholeNumber('max_total_submits', 'Questionnaire Opportunities per Participant');
        if (!this.isEditMode && this.numberOfIntervals > 0 && this.formData.max_daily_submits > this.numberOfIntervals) {
          add('max_daily_submits', `${this.trans('Maximum Submissions per Day')}: ${this.trans('Cannot exceed number of intervals')} (${this.numberOfIntervals})`);
        }
      }

      if (this.formData.questions.length === 0) {
        add('questions', this.trans('Add at least one item.'));
      }
      this.formData.questions.forEach((question, index) => {
        const item = this.trans('Item {number}').replace('{number}', index + 1);
        for (const issue of this.questionIssues(question, index)) {
          issues.push({ field: issue.field, message: `${item}: ${issue.message}`, questionKey: this.questionKey(question) });
        }
      });

      return issues;
    },

    // The red border of an input whose field blocks the save, after a save
    // attempt and while the field is wrong. Important, so it wins over the
    // input's own border colour.
    errorBorder(field) {
      return this.saveAttempted && this.fieldErrors[field] ? 'border-red-500!' : '';
    },

    itemErrorBorder(index, name) {
      return this.errorBorder(`questions.${index}.${name}`);
    },

    hasQuestionError(index) {
      return this.questionIssues(this.formData.questions[index], index).length > 0;
    },

    // An item shows its errors red unless it was added since the last save attempt.
    showsQuestionError(index) {
      const question = this.formData.questions[index];
      return this.saveAttempted && !this.uncheckedKeys.includes(this.questionKey(question)) && this.hasQuestionError(index);
    },

    // What blocks saving this question, as {field, message}. A whole number
    // is only checked where save() sends the value.
    questionIssues(question, index) {
      const issues = [];
      const add = (name, message) => issues.push({ field: `questions.${index}.${name}`, message });
      const config = question.config || {};
      const wholeNumber = (name, value, label) => {
        if (!this.isWholeNumber(value)) {
          add(name, `${this.trans(label)}: ${this.trans('Enter a whole number.')}`);
        }
      };

      if (!question.text) add('text', this.trans('Enter the item text.'));
      if (!question.type) add('type', this.trans('Choose an item type.'));
      const itemId = question.itemId;
      if (!Number.isInteger(itemId) || itemId < 1 || itemId > 999) {
        add('item_id', this.trans('An item ID must be a whole number from 1 to 999.'));
      } else if (this.formData.questions.some(other => other !== question && other.itemId === itemId)) {
        add('item_id', this.trans('Two items have the same ID.'));
      } else if (this.idsLocked && !question.uuid && itemId <= this.openedHighestItemId) {
        add('item_id', this.trans('This questionnaire already has answers, so a new item needs an ID above :highest: a lower one may belong to a deleted item that has answers.').replace(':highest', this.openedHighestItemId));
      }

      if (this.showsOptions(question) && this.optionCount(question) < 2) {
        add('answers', question.type === 'rangeValues'
          ? this.trans('Add at least 2 labels.')
          : this.trans('Add at least 2 answering options.'));
      }

      if (question.type === 'fileUpload') {
        const message = this.trans('Set a maximum file size and at least one file format.');
        if (this.fileUploadSizeMissing(question)) add('maxFileSize', message);
        if (this.fileUploadFormatsMissing(question)) add('allowedFormats', message);
      }

      if (question.type === 'number' || question.type === 'range') {
        wholeNumber('minValue', config.minValue, 'Min Value');
        wholeNumber('maxValue', config.maxValue, 'Max Value');
      }
      if (question.type === 'number' && config.maxDigits) {
        wholeNumber('maxDigits', config.maxDigits, 'Max Digits (Optional)');
      }
      if (question.useTimer && (question.type !== 'display' || this.showsDisabledOptions(question))) {
        wholeNumber('timerSeconds', question.timerSeconds, 'Time limit (seconds)');
      }
      if (question.type === 'photoUpload') {
        wholeNumber('quality', config.photoUploadOptions?.quality, 'Quality (optional)');
      }
      if (question.type === 'audioUpload') {
        const options = config.audioUploadOptions;
        wholeNumber('maxAudioLength', options?.maxAudioLength, 'Max audio length (seconds, optional)');
        if (this.mediaLengthTooShort(options?.maxAudioLength)) {
          add('maxAudioLength', this.trans('Maximum audio length must be at least 1 second.'));
        }
        if (this.mediaFileSizeInvalid(options?.maxFileSize)) {
          add('maxFileSize', this.trans('An audio upload maximum file size must be between 1 and :limit MB.').replace(':limit', MAX_FILE_SIZE_MB));
        }
      }
      if (question.type === 'videoUpload') {
        const options = config.videoUploadOptions;
        wholeNumber('maxVideoLength', options?.maxVideoLength, 'Max video length (seconds, optional)');
        if (this.mediaLengthTooShort(options?.maxVideoLength)) {
          add('maxVideoLength', this.trans('Maximum video length must be at least 1 second.'));
        }
        if (this.mediaFileSizeInvalid(options?.maxFileSize)) {
          add('maxFileSize', this.trans('A video upload maximum file size must be between 1 and :limit MB.').replace(':limit', MAX_FILE_SIZE_MB));
        }
      }

      if (this.savesJump(question)) {
        wholeNumber('jumpCondition', question.jumpCondition, 'Jump Condition (answer value)');
        wholeNumber('jumpOver', question.jumpOver, 'Jump Over (number of items)');
        if (this.jumpSkipsEverything(question, index)) {
          add('jumpOver', this.trans('A jump must leave at least one item after it.'));
        }
      }

      if (question.randomizationMode === 'group' &&
          !(Number.isInteger(question.randomizationGroupId) && question.randomizationGroupId >= 1)) {
        add('randomizationGroupId', this.trans('Enter a whole number of at least 1 as the randomization group.'));
      }

      return issues;
    },

    isBlank(value) {
      return value === '' || value === null || value === undefined;
    },

    // Empty counts as whole: an empty count field is optional. A saved value
    // can come back as a string of digits.
    isWholeNumber(value) {
      if (this.isBlank(value)) return true;
      if (typeof value === 'string') return /^\s*-?\d+\s*$/.test(value);

      return Number.isInteger(value);
    },

    // A group wins over a random position: the app ignores the position of
    // an item in a group.
    randomizationModeOf(question) {
      if (question.randomizationGroupId) return 'group';
      if (question.randomPositionWithinQuestionnaire) return 'position';
      return 'none';
    },

    // Picking one randomization clears the other.
    setRandomizationMode(question, mode) {
      question.randomizationMode = mode;
      question.randomPositionWithinQuestionnaire = mode === 'position';
      if (mode !== 'group') {
        question.randomizationGroupId = null;
      }
    },

    async useProjectDates() {
      try {
        // Fetch project data including MART config
        const response = await window.axios.get(`/projects/${this.projectId}`);
        const project = response.data;

        // Check if project has MART config with dates
        if (project.martConfig && project.martConfig.projectOptions) {
          const projectOptions = project.martConfig.projectOptions;

          // Set start date/time from project
          if (projectOptions.startDateAndTime) {
            this.formData.start_date_time = {
              date: projectOptions.startDateAndTime.date || '',
              time: projectOptions.startDateAndTime.time || '09:00'
            };
          }

          // Set end date/time from project (only for repeating questionnaires)
          if (this.formData.type === 'repeating' && projectOptions.endDateAndTime) {
            this.formData.end_date_time = {
              date: projectOptions.endDateAndTime.date || '',
              time: projectOptions.endDateAndTime.time || '21:00'
            };
          }

          emitter.emit('show-snackbar', this.trans('Project dates applied successfully'));
        } else {
          emitter.emit('show-snackbar', this.trans('No project dates found'));
        }
      } catch (error) {
        console.error('Error fetching project dates:', error);
        emitter.emit('show-snackbar', this.trans('Failed to load project dates'));
      }
    },

    close() {
      this.$emit('close');
    }
  }
};
</script>