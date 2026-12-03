import { mount, flushPromises } from '@vue/test-utils';
import MartQuestionnaireManager from '@/components/mart/MartQuestionnaireManager.vue';

jest.mock('@/emitter.js', () => ({ emitter: { emit: jest.fn() } }));

function schedule(fields) {
  return {
    id: 1,
    questionnaire_id: 1,
    name: 'Questionnaire',
    type: 'single',
    is_ios_data_donation: false,
    is_android_data_donation: false,
    timing_config: {},
    notification_config: { show_progress_bar: true, show_notifications: true },
    questions: [],
    ...fields,
  };
}

async function listOf(schedules) {
  window.axios = { get: jest.fn().mockResolvedValue({ data: { questionnaires: schedules } }) };
  const wrapper = mount(MartQuestionnaireManager, {
    props: { projectId: 1 },
    global: { stubs: { AddEditQuestionnaireDialog: true, VersionHistoryModal: true, SchedulePreview: true } },
  });
  await flushPromises();

  return wrapper;
}

function badges(wrapper, label) {
  return wrapper.findAll('span').filter(span => span.text() === label);
}

// The app always shows the progress bar for a data donation questionnaire and
// never sends a notification for one, so the list has no badges to show.
describe('MartQuestionnaireManager progress bar and notification badges', () => {
  it('shows both badges for a questionnaire that is not a data donation one', async () => {
    const wrapper = await listOf([schedule({})]);

    expect([badges(wrapper, 'Notifications').length, badges(wrapper, 'Progress bar').length]).toEqual([1, 1]);
  });

  it('hides both badges for an iOS data donation questionnaire', async () => {
    const wrapper = await listOf([schedule({ is_ios_data_donation: true })]);

    expect([badges(wrapper, 'Notifications').length, badges(wrapper, 'Progress bar').length]).toEqual([0, 0]);
  });

  it('hides both badges for an Android data donation questionnaire', async () => {
    const wrapper = await listOf([schedule({ is_android_data_donation: true })]);

    expect([badges(wrapper, 'Notifications').length, badges(wrapper, 'Progress bar').length]).toEqual([0, 0]);
  });

  it('keeps the badges of the other questionnaires next to a data donation one', async () => {
    const wrapper = await listOf([
      schedule({ id: 1, questionnaire_id: 1, is_ios_data_donation: true }),
      schedule({ id: 2, questionnaire_id: 2 }),
    ]);

    expect([badges(wrapper, 'Notifications').length, badges(wrapper, 'Progress bar').length]).toEqual([1, 1]);
  });
});

describe('MartQuestionnaireManager opening a questionnaire', () => {
  async function managerOpening(openQuestionnaireId, editable = true) {
    window.axios = {
      get: jest.fn().mockResolvedValue({ data: { questionnaires: [
        schedule({ id: 7, questionnaire_id: 1 }),
        schedule({ id: 8, questionnaire_id: 2 }),
      ] } }),
    };
    const wrapper = mount(MartQuestionnaireManager, {
      props: { projectId: 1, editable, openQuestionnaireId },
      global: { stubs: { AddEditQuestionnaireDialog: true, VersionHistoryModal: true, SchedulePreview: true } },
    });
    await flushPromises();

    return wrapper;
  }

  it('opens the asked questionnaire in the editor', async () => {
    const wrapper = await managerOpening(2);

    expect(wrapper.vm.selectedSchedule.id).toBe(8);
  });

  it('opens no editor without a questionnaire', async () => {
    const wrapper = await managerOpening(null);

    expect(wrapper.vm.showScheduleDialog).toBe(false);
  });

  it('opens no editor for a project that is not editable', async () => {
    const wrapper = await managerOpening(2, false);

    expect(wrapper.vm.showScheduleDialog).toBe(false);
  });
});

describe('MartQuestionnaireManager reassign questionnaire IDs', () => {
  async function manager(locked) {
    window.axios = {
      get: jest.fn().mockResolvedValue({ data: { questionnaires: [schedule({ id: 1, questionnaire_id: 4 }), schedule({ id: 2, questionnaire_id: 9 })], questionnaire_ids_locked: locked } }),
      post: jest.fn().mockResolvedValue({ data: { success: true } }),
    };
    const wrapper = mount(MartQuestionnaireManager, {
      props: { projectId: 1, editable: true },
      global: { stubs: { AddEditQuestionnaireDialog: true, VersionHistoryModal: true, SchedulePreview: true } },
    });
    await flushPromises();

    return wrapper;
  }

  it('asks the server to number the questionnaires 1 to N', async () => {
    const wrapper = await manager(false);
    await wrapper.find('#reassign-questionnaire-ids').trigger('click');

    expect(window.axios.post).toHaveBeenCalledWith('/projects/1/questionnaires/reassign-ids');
  });

  it('loads the list again after reassigning', async () => {
    const wrapper = await manager(false);
    await wrapper.find('#reassign-questionnaire-ids').trigger('click');
    await flushPromises();

    expect(window.axios.get).toHaveBeenCalledTimes(2);
  });

  it('disables reassigning once participants have logged in', async () => {
    const wrapper = await manager(true);

    expect(wrapper.find('#reassign-questionnaire-ids').attributes('disabled')).toBeDefined();
  });
});

// The questionnaire's own version, raised by saves that change its content,
// not the highest item version.
describe('MartQuestionnaireManager questionnaire version', () => {
  it('shows the questionnaire version', async () => {
    const wrapper = await listOf([schedule({ version: 3, questions: [{ version: 7 }] })]);

    expect(wrapper.find('[data-test="questionnaire-version"]').text()).toBe('Version 3');
  });

  it('shows version 1 for a questionnaire saved before versions existed', async () => {
    const wrapper = await listOf([schedule({})]);

    expect(wrapper.find('[data-test="questionnaire-version"]').text()).toBe('Version 1');
  });
});
