import { mount } from '@vue/test-utils';
import EditProject from '@/components/editproject.vue';

const martInputs = (projectOptions) => JSON.stringify([{
  type: 'mart',
  name: 'MART Configuration',
  answers: [],
  projectOptions: { projectPassword: 'study-password', ...projectOptions },
}]);

const metagInputs = JSON.stringify([{ name: 'Mood', type: 'text', mandatory: true, answers: [] }]);

function mountWith(inputs) {
  return mount(EditProject, {
    props: {
      editable: true,
      project: {
        id: 1,
        name: 'Study',
        description: 'A study',
        created_at: '2026-01-01',
        inputs,
      },
      config: { available: ['text'] },
    },
  });
}

const androidBreak = (wrapper) => wrapper.find('input#min-break-android-stats');
const donationBreak = (wrapper) => wrapper.find('input#min-break-data-donation');

async function savedProjectOptions(wrapper) {
  await wrapper.vm.save();
  const inputs = JSON.parse(window.axios.patch.mock.calls[0][1].inputs);

  return inputs.find((input) => input.type === 'mart').projectOptions;
}

describe('EditProject minimum breaks', () => {
  beforeEach(() => {
    window.axios = { patch: jest.fn().mockResolvedValue({ data: 'Project updated' }) };
  });

  it('shows both minimum breaks on a MART project', () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true, collectDataDonations: true }));

    expect(androidBreak(wrapper).exists()).toBe(true);
    expect(donationBreak(wrapper).exists()).toBe(true);
  });

  it('shows the data donation break while Android stats are off', () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: false, collectDataDonations: true }));

    expect(androidBreak(wrapper).exists()).toBe(false);
    expect(donationBreak(wrapper).exists()).toBe(true);
  });

  it('shows neither minimum break on a MeTag project', () => {
    const wrapper = mountWith(metagInputs);

    expect(androidBreak(wrapper).exists()).toBe(false);
    expect(donationBreak(wrapper).exists()).toBe(false);
  });

  it('leaves both minimum breaks blank on a project without them', () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true, collectDataDonations: true }));

    expect(androidBreak(wrapper).element.value).toBe('');
    expect(donationBreak(wrapper).element.value).toBe('');
  });

  it('loads the stored minimum breaks', () => {
    const wrapper = mountWith(martInputs({
      collectAndroidStats: true,
      minBreakBetweenDataDonationQuestionnaires: 1,
      minBreakBetweenAndroidStats: 6,
    }));

    expect(donationBreak(wrapper).element.value).toBe('1');
    expect(androidBreak(wrapper).element.value).toBe('6');
  });

  it('saves the minimum breaks as numbers', async () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true, collectDataDonations: true }));
    await donationBreak(wrapper).setValue('1.5');
    await androidBreak(wrapper).setValue('6');

    const projectOptions = await savedProjectOptions(wrapper);

    expect(projectOptions.minBreakBetweenDataDonationQuestionnaires).toBe(1.5);
    expect(projectOptions.minBreakBetweenAndroidStats).toBe(6);
  });

  it('saves a zero minimum break as zero', async () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true }));
    await androidBreak(wrapper).setValue('0');

    const projectOptions = await savedProjectOptions(wrapper);

    expect(projectOptions.minBreakBetweenAndroidStats).toBe(0);
  });

  it('removes a minimum break whose field was emptied', async () => {
    const wrapper = mountWith(martInputs({
      collectAndroidStats: true,
      minBreakBetweenDataDonationQuestionnaires: 1,
      minBreakBetweenAndroidStats: 6,
    }));
    await donationBreak(wrapper).setValue('');
    await androidBreak(wrapper).setValue('');

    const projectOptions = await savedProjectOptions(wrapper);

    expect(projectOptions).not.toHaveProperty('minBreakBetweenDataDonationQuestionnaires');
    expect(projectOptions).not.toHaveProperty('minBreakBetweenAndroidStats');
  });

  it('loads back what it saved', async () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true, collectDataDonations: true }));
    await donationBreak(wrapper).setValue('2.5');
    await androidBreak(wrapper).setValue('4');
    await wrapper.vm.save();

    const reopened = mountWith(window.axios.patch.mock.calls[0][1].inputs);

    expect(donationBreak(reopened).element.value).toBe('2.5');
    expect(androidBreak(reopened).element.value).toBe('4');
  });

  it('loads a stored zero minimum break', () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true, minBreakBetweenAndroidStats: 0 }));

    expect(androidBreak(wrapper).element.value).toBe('0');
  });

  it('saves a minimum break stored as a string as a number', async () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true, minBreakBetweenAndroidStats: '6' }));

    const projectOptions = await savedProjectOptions(wrapper);

    expect(projectOptions.minBreakBetweenAndroidStats).toBe(6);
  });

  // The API leaves a negative break out, so the editor doesn't keep one it
  // would show but never send.
  it('removes a negative minimum break on save', async () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true, minBreakBetweenAndroidStats: 6 }));
    await androidBreak(wrapper).setValue('-1');

    const projectOptions = await savedProjectOptions(wrapper);

    expect(projectOptions).not.toHaveProperty('minBreakBetweenAndroidStats');
  });

  it('removes a stored minimum break that is not a number on save', async () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true, minBreakBetweenDataDonationQuestionnaires: '1,5' }));

    const projectOptions = await savedProjectOptions(wrapper);

    expect(projectOptions).not.toHaveProperty('minBreakBetweenDataDonationQuestionnaires');
  });

  it('sends neither minimum break when saving a MeTag project', async () => {
    const wrapper = mountWith(metagInputs);

    await wrapper.vm.save();

    const payload = window.axios.patch.mock.calls[0][1];
    expect(payload.inputs).not.toContain('minBreakBetween');
  });
});

// The app collects device infos only while collectDeviceInfos is true, and the
// API sends true for a project that never set it.
describe('EditProject project password', () => {
  const passwordField = (wrapper) => wrapper.find('input#mart-project-password');

  beforeEach(() => {
    window.axios = { patch: jest.fn().mockResolvedValue({ data: 'Project updated' }) };
  });

  it('shows the password field on a MART project', () => {
    expect(passwordField(mountWith(martInputs({}))).exists()).toBe(true);
  });

  it('shows no password field on a MeTag project', () => {
    expect(passwordField(mountWith(metagInputs)).exists()).toBe(false);
  });

  it('loads the stored password', () => {
    expect(passwordField(mountWith(martInputs({ projectPassword: 'spring' }))).element.value).toBe('spring');
  });

  it('saves the password trimmed', async () => {
    const wrapper = mountWith(martInputs({}));
    await passwordField(wrapper).setValue('  autumn ');

    expect((await savedProjectOptions(wrapper)).projectPassword).toBe('autumn');
  });

  it('does not save without a password', async () => {
    const wrapper = mountWith(martInputs({}));
    await passwordField(wrapper).setValue('   ');
    await wrapper.vm.save();

    expect(window.axios.patch).not.toHaveBeenCalled();
  });
});

describe('EditProject device infos', () => {
  beforeEach(() => {
    window.axios = { patch: jest.fn().mockResolvedValue({ data: 'Project updated' }) };
  });

  const deviceInfos = (wrapper) => wrapper.find('input#collect-device-infos');

  it('ticks Collect Device Infos on a project that never set it', () => {
    const wrapper = mountWith(martInputs({}));

    expect(deviceInfos(wrapper).element.checked).toBe(true);
  });

  it('loads Collect Device Infos turned off', () => {
    const wrapper = mountWith(martInputs({ collectDeviceInfos: false }));

    expect(deviceInfos(wrapper).element.checked).toBe(false);
  });

  it('saves Collect Device Infos turned off', async () => {
    const wrapper = mountWith(martInputs({}));
    await deviceInfos(wrapper).setValue(false);

    const projectOptions = await savedProjectOptions(wrapper);

    expect(projectOptions.collectDeviceInfos).toBe(false);
  });

  it('saves Collect Device Infos turned on', async () => {
    const wrapper = mountWith(martInputs({ collectDeviceInfos: false }));
    await deviceInfos(wrapper).setValue(true);

    const projectOptions = await savedProjectOptions(wrapper);

    expect(projectOptions.collectDeviceInfos).toBe(true);
  });

  it('shows no Collect Device Infos on a MeTag project', () => {
    const wrapper = mountWith(metagInputs);

    expect(deviceInfos(wrapper).exists()).toBe(false);
  });
});

// Participants type the project ID into the MART app to log in.
describe('EditProject project ID', () => {
  it('shows the project ID on a MART project', () => {
    const wrapper = mountWith(martInputs({}));

    expect(wrapper.find('[data-test="project-id"]').text()).toBe('1');
  });

  it('shows no project ID on a MeTag project', () => {
    const wrapper = mountWith(metagInputs);

    expect(wrapper.find('[data-test="project-id"]').exists()).toBe(false);
  });
});

describe('EditProject collect data donations', () => {
  const checkbox = (wrapper) => wrapper.find('input#collect-data-donations');
  const questionnaires = (schedules) => jest.fn().mockResolvedValue({ data: { questionnaires: schedules } });
  const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

  beforeEach(() => {
    window.axios = {
      patch: jest.fn().mockResolvedValue({ data: 'Project updated' }),
      get: questionnaires([]),
    };
  });

  it('hides the data donation break while it is off', () => {
    const wrapper = mountWith(martInputs({ collectDataDonations: false }));

    expect(donationBreak(wrapper).exists()).toBe(false);
  });

  it('shows the data donation break when it is checked', async () => {
    const wrapper = mountWith(martInputs({ collectDataDonations: false }));
    await checkbox(wrapper).setValue(true);

    expect(donationBreak(wrapper).exists()).toBe(true);
  });

  it('is off for a project without a break or a data donation questionnaire', () => {
    const wrapper = mountWith(martInputs({}));

    expect(checkbox(wrapper).element.checked).toBe(false);
  });

  it('is on for a project with a data donation break', () => {
    const wrapper = mountWith(martInputs({ minBreakBetweenDataDonationQuestionnaires: 2 }));

    expect(checkbox(wrapper).element.checked).toBe(true);
  });

  it('is on for a project with a data donation questionnaire', async () => {
    window.axios.get = questionnaires([{ id: 1, is_android_data_donation: true }]);
    const wrapper = mountWith(martInputs({}));
    await settle();

    expect(checkbox(wrapper).element.checked).toBe(true);
  });

  it('keeps a saved off over a data donation questionnaire', async () => {
    window.axios.get = questionnaires([{ id: 1, is_ios_data_donation: true }]);
    const wrapper = mountWith(martInputs({ collectDataDonations: false }));
    await settle();

    expect(checkbox(wrapper).element.checked).toBe(false);
  });

  it('stays off when the questionnaires cannot be loaded', async () => {
    window.axios.get = jest.fn().mockRejectedValue(new Error('offline'));
    const wrapper = mountWith(martInputs({}));
    await settle();

    expect(checkbox(wrapper).element.checked).toBe(false);
  });

  it('saves the setting in the project options', async () => {
    const wrapper = mountWith(martInputs({}));
    await checkbox(wrapper).setValue(true);

    const projectOptions = await savedProjectOptions(wrapper);

    expect(projectOptions.collectDataDonations).toBe(true);
  });
});

describe('EditProject questionnaires', () => {
  beforeEach(() => {
    window.axios = { patch: jest.fn(), get: jest.fn().mockResolvedValue({ data: { questionnaires: [] } }) };
  });

  it('leaves the questionnaires to their own overlay', () => {
    expect(mountWith(martInputs({})).findComponent({ name: 'MartQuestionnaireManager' }).exists()).toBe(false);
  });
});

describe('EditProject availability window', () => {
  const window_ = { startDateAndTime: { date: '2026-12-01', time: '08:00' }, endDateAndTime: { date: '2026-12-31', time: '20:00' } };

  it('clears the end time when the end date is removed', async () => {
    const wrapper = mountWith(martInputs(window_));
    wrapper.vm.projectData.projectEndDate = '';
    await wrapper.vm.$nextTick();

    expect(wrapper.vm.projectData.projectEndTime).toBe('');
  });

  it('clears the start time when the start date is removed', async () => {
    const wrapper = mountWith(martInputs(window_));
    wrapper.vm.projectData.projectStartDate = '';
    await wrapper.vm.$nextTick();

    expect(wrapper.vm.projectData.projectStartTime).toBe('');
  });

  it('keeps the end time when the end date changes', async () => {
    const wrapper = mountWith(martInputs(window_));
    wrapper.vm.projectData.projectEndDate = '2027-01-15';
    await wrapper.vm.$nextTick();

    expect(wrapper.vm.projectData.projectEndTime).toBe('20:00');
  });
});

describe('EditProject pages', () => {
  const page = { name: 'Welcome', content: '<p>Hi</p>', buttonText: 'Continue' };

  it('puts the add page button after the last page', () => {
    const wrapper = mountWith(martInputs({ pages: [page, { ...page, name: 'Second' }] }));
    const pageInputs = wrapper.findAll('input[type="text"]').filter((input) => input.element.value === 'Second');
    const addPage = wrapper.find('[data-test="add-page"]').element;

    expect(pageInputs[0].element.compareDocumentPosition(addPage) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
  });

  it('adds a page at the end', async () => {
    const wrapper = mountWith(martInputs({ pages: [page] }));
    await wrapper.find('[data-test="add-page"]').trigger('click');

    expect(wrapper.vm.projectData.pages).toHaveLength(2);
  });

  describe('special page purpose', () => {
    const successLabel = (index) => mountWith(martInputs({ pages: [{ ...page, pageType: 'success' }, { ...page, name: 'Second' }] }))
      .find(`label[for="page-type-success-${index}"]`);

    it('greys out the whole label of a type another page holds', () => {
      expect(successLabel(1).classes()).toEqual(expect.arrayContaining(['text-gray-400']));
    });

    it('drops the dark text from the label of a type another page holds', () => {
      expect(successLabel(1).classes()).not.toContain('text-gray-700');
    });

    it('keeps the label dark on the page that holds the type', () => {
      expect(successLabel(0).classes()).toContain('text-gray-700');
    });
  });
});
