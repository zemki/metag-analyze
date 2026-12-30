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

  it('shows the Android stats break on a MART project', () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true }));

    expect(androidBreak(wrapper).exists()).toBe(true);
  });

  it('leaves the data donation break to the questionnaire editor', () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true, minBreakBetweenDataDonationQuestionnaires: 2 }));

    expect(donationBreak(wrapper).exists()).toBe(false);
  });

  it('shows neither minimum break on a MeTag project', () => {
    const wrapper = mountWith(metagInputs);

    expect(androidBreak(wrapper).exists()).toBe(false);
    expect(donationBreak(wrapper).exists()).toBe(false);
  });

  it('leaves the Android stats break blank on a project without one', () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true }));

    expect(androidBreak(wrapper).element.value).toBe('');
  });

  it('loads the stored Android stats break', () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true, minBreakBetweenAndroidStats: 6 }));

    expect(androidBreak(wrapper).element.value).toBe('6');
  });

  it('saves the Android stats break as a number', async () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true }));
    await androidBreak(wrapper).setValue('1.5');

    const projectOptions = await savedProjectOptions(wrapper);

    expect(projectOptions.minBreakBetweenAndroidStats).toBe(1.5);
  });

  it('passes the stored data donation break through on save', async () => {
    const wrapper = mountWith(martInputs({ minBreakBetweenDataDonationQuestionnaires: 2 }));

    const projectOptions = await savedProjectOptions(wrapper);

    expect(projectOptions.minBreakBetweenDataDonationQuestionnaires).toBe(2);
  });

  it('saves a zero minimum break as zero', async () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true }));
    await androidBreak(wrapper).setValue('0');

    const projectOptions = await savedProjectOptions(wrapper);

    expect(projectOptions.minBreakBetweenAndroidStats).toBe(0);
  });

  it('removes a minimum break whose field was emptied', async () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true, minBreakBetweenAndroidStats: 6 }));
    await androidBreak(wrapper).setValue('');

    const projectOptions = await savedProjectOptions(wrapper);

    expect(projectOptions).not.toHaveProperty('minBreakBetweenAndroidStats');
  });

  it('loads back what it saved', async () => {
    const wrapper = mountWith(martInputs({ collectAndroidStats: true }));
    await androidBreak(wrapper).setValue('4');
    await wrapper.vm.save();

    const reopened = mountWith(window.axios.patch.mock.calls[0][1].inputs);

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
    const wrapper = mountWith(martInputs({ collectAndroidStats: true, minBreakBetweenAndroidStats: '1,5' }));

    const projectOptions = await savedProjectOptions(wrapper);

    expect(projectOptions).not.toHaveProperty('minBreakBetweenAndroidStats');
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

describe('EditProject app language', () => {
  const languageField = (wrapper) => wrapper.find('select#mart-language');

  beforeEach(() => {
    window.axios = { patch: jest.fn().mockResolvedValue({ data: 'Project updated' }) };
  });

  it('shows the app language field on a MART project', () => {
    expect(languageField(mountWith(martInputs({}))).exists()).toBe(true);
  });

  it('shows no app language field on a MeTag project', () => {
    expect(languageField(mountWith(metagInputs)).exists()).toBe(false);
  });

  it.each(['de', 'en', 'es'])('loads the stored app language %s', (language) => {
    expect(languageField(mountWith(martInputs({ language }))).element.value).toBe(language);
  });

  it('leaves the app language unset on a project without one', () => {
    expect(languageField(mountWith(martInputs({}))).element.value).toBe('');
  });

  it('loads an unsupported stored app language as unset', () => {
    expect(languageField(mountWith(martInputs({ language: 'fr' }))).element.value).toBe('');
  });

  it('saves the chosen app language', async () => {
    const wrapper = mountWith(martInputs({}));
    await languageField(wrapper).setValue('en');

    expect((await savedProjectOptions(wrapper)).language).toBe('en');
  });

  it('removes the app language when switched back to unset', async () => {
    const wrapper = mountWith(martInputs({ language: 'de' }));
    await languageField(wrapper).setValue('');

    expect(await savedProjectOptions(wrapper)).not.toHaveProperty('language');
  });

  it('loads back the app language it saved', async () => {
    const wrapper = mountWith(martInputs({}));
    await languageField(wrapper).setValue('es');
    await wrapper.vm.save();

    const reopened = mountWith(window.axios.patch.mock.calls[0][1].inputs);

    expect(languageField(reopened).element.value).toBe('es');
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

describe('EditProject data donations', () => {
  beforeEach(() => {
    window.axios = { patch: jest.fn().mockResolvedValue({ data: 'Project updated' }) };
  });

  it('has no data donation switch', () => {
    const wrapper = mountWith(martInputs({ collectDataDonations: true }));

    expect(wrapper.find('input#collect-data-donations').exists()).toBe(false);
  });

  it('drops a stored data donation switch on save', async () => {
    const wrapper = mountWith(martInputs({ collectDataDonations: true }));

    const projectOptions = await savedProjectOptions(wrapper);

    expect(projectOptions).not.toHaveProperty('collectDataDonations');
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

  it('ticks "first app start" for a new page', async () => {
    const wrapper = mountWith(martInputs({ pages: [] }));
    await wrapper.find('[data-test="add-page"]').trigger('click');

    expect(wrapper.vm.projectData.pages[0].showOnFirstAppStart).toBe(true);
  });

  it('keeps the stored "first app start" value of an existing page', () => {
    const wrapper = mountWith(martInputs({ pages: [{ ...page, showOnFirstAppStart: false }] }));

    expect(wrapper.vm.projectData.pages[0].showOnFirstAppStart).toBe(false);
  });

  it('shows the HTML help text with its tags as text', () => {
    const wrapper = mountWith(martInputs({ pages: [page] }));

    expect(wrapper.text()).toContain('(e.g., <h1>, <p>, <strong>, <br>, etc.)');
  });

  describe('preview', () => {
    const previewOf = async (content) => {
      const wrapper = mountWith(martInputs({ pages: [{ ...page, content }] }));
      await wrapper.find('[data-test="toggle-page-preview"]').trigger('click');

      return wrapper.find('[data-test="page-preview"]');
    };

    it('is hidden until asked for', () => {
      const wrapper = mountWith(martInputs({ pages: [page] }));

      expect(wrapper.find('[data-test="page-preview"]').exists()).toBe(false);
    });

    it('renders in an iframe without any sandbox permission', async () => {
      expect((await previewOf('<p>Hi</p>')).attributes('sandbox')).toBe('');
    });

    it('shows the typed HTML in the iframe document', async () => {
      expect((await previewOf('<p>Hi</p>')).attributes('srcdoc')).toContain('<p>Hi</p>');
    });

    it('is hidden again by the same button', async () => {
      const wrapper = mountWith(martInputs({ pages: [page] }));
      const toggle = wrapper.find('[data-test="toggle-page-preview"]');
      await toggle.trigger('click');
      await toggle.trigger('click');

      expect(wrapper.find('[data-test="page-preview"]').exists()).toBe(false);
    });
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
