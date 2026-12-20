import { shallowMount } from '@vue/test-utils';
import ProjectCasesView from '@/components/ProjectCasesView.vue';

// The server refuses the treemap for MART projects, so the menu must not offer
// it. A project's questions can come before the MART marker in `inputs`.
describe('ProjectCasesView actions menu', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
  });

  const menuLink = async (projectInputs, path) => {
    const wrapper = shallowMount(ProjectCasesView, {
      props: { project: { id: 1, name: 'Study', description: 'A study' }, projectInputs },
    });
    await wrapper.setData({ actionsDropdownOpen: true });

    return wrapper.find(`a[href$="${path}"]`);
  };
  const treemapLink = (projectInputs) => menuLink(projectInputs, '/treemap');

  it('offers the Notification Center on a MeTag project', async () => {
    const link = await menuLink(JSON.stringify([{ name: 'Mood', type: 'text' }]), '/notifications');

    expect(link.exists()).toBe(true);
  });

  it('hides the Notification Center on a MART project', async () => {
    const link = await menuLink(JSON.stringify([{ type: 'mart' }]), '/notifications');

    expect(link.exists()).toBe(false);
  });

  it('hides the actions menu on a MART project', () => {
    const wrapper = shallowMount(ProjectCasesView, {
      props: { project: { id: 1, name: 'Study', description: 'A study' }, projectInputs: JSON.stringify([{ type: 'mart' }]) },
    });

    expect(wrapper.find('[data-test="actions-menu"]').exists()).toBe(false);
  });

  it('offers the treemap on a MeTag project', async () => {
    const link = await treemapLink(JSON.stringify([{ name: 'Mood', type: 'text' }]));

    expect(link.exists()).toBe(true);
  });

  it('hides the treemap on a MART project', async () => {
    const link = await treemapLink(JSON.stringify([{ type: 'mart' }]));

    expect(link.exists()).toBe(false);
  });

  it('hides the treemap wherever the MART marker sits', async () => {
    const link = await treemapLink(JSON.stringify([{ name: 'Mood', type: 'text' }, { type: 'mart' }]));

    expect(link.exists()).toBe(false);
  });
});

// MART questions live in the MART database, so the project page offers their
// list, with the values the answers are stored as. MeTag keeps its own views.
describe('ProjectCasesView MART questions', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
  });

  const questionsButton = (projectInputs) => shallowMount(ProjectCasesView, {
    props: { project: { id: 1, name: 'Study', description: 'A study' }, projectInputs },
  }).find('[data-test="mart-questions"]');

  it('offers the questions on a MART project', () => {
    expect(questionsButton(JSON.stringify([{ type: 'mart' }])).exists()).toBe(true);
  });

  it('offers no MART questions on a MeTag project', () => {
    expect(questionsButton(JSON.stringify([{ name: 'Mood', type: 'text' }])).exists()).toBe(false);
  });

  it('opens the list from the button', async () => {
    const wrapper = shallowMount(ProjectCasesView, {
      props: { project: { id: 1, name: 'Study', description: 'A study' }, projectInputs: JSON.stringify([{ type: 'mart' }]) },
    });

    await wrapper.find('[data-test="mart-questions"]').trigger('click');

    expect(wrapper.findComponent({ name: 'MartQuestionsModal' }).exists()).toBe(true);
  });
});

// The case rows and the case strip take their MeTag-only actions (QR code login,
// close early) from these capabilities. MART participants sign in with email and
// password, so a MART project offers no QR code.
describe('ProjectCasesView capabilities', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
  });

  const capabilities = (projectInputs) => shallowMount(ProjectCasesView, {
    props: { project: { id: 1, name: 'Study', description: 'A study' }, projectInputs },
  }).vm.capabilities;

  it('offers the QR code on a MeTag project', () => {
    expect(capabilities(JSON.stringify([{ name: 'Mood', type: 'text' }])).showQRAction).toBe(true);
  });

  it('offers no QR code on a MART project', () => {
    expect(capabilities(JSON.stringify([{ type: 'mart' }])).showQRAction).toBe(false);
  });

  it('offers no early close on a MART project', () => {
    expect(capabilities(JSON.stringify([{ type: 'mart' }])).showCloseEarlyAction).toBe(false);
  });

  it('marks the project it gives the case rows as MART', () => {
    const wrapper = shallowMount(ProjectCasesView, {
      props: { project: { id: 1, name: 'Study', description: 'A study' }, projectInputs: JSON.stringify([{ type: 'mart' }]) },
    });

    expect(wrapper.vm.localProject.is_mart_project).toBe(true);
  });
});

// Participants type the project ID into the MART app to log in.
describe('ProjectCasesView project ID', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
  });

  const projectId = (projectInputs) => shallowMount(ProjectCasesView, {
    props: { project: { id: 42, name: 'Study', description: 'A study' }, projectInputs },
  }).find('[data-test="project-id"]');

  it('shows the project ID on a MART project', () => {
    expect(projectId(JSON.stringify([{ type: 'mart' }])).text()).toBe('42');
  });

  it('shows no project ID on a MeTag project', () => {
    expect(projectId(JSON.stringify([{ name: 'Mood', type: 'text' }])).exists()).toBe(false);
  });
});

// The project password sits next to the project ID, for MART projects only.
describe('ProjectCasesView project password', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
  });

  const password = (projectInputs, projectPassword) => shallowMount(ProjectCasesView, {
    props: { project: { id: 42, name: 'Study', description: 'A study' }, projectInputs, projectPassword },
  }).find('[data-test="project-password"]');

  it('shows the project password on a MART project', () => {
    expect(password(JSON.stringify([{ type: 'mart' }]), 'Spring-Study').text()).toBe('Spring-Study');
  });

  it('shows no project password on a MeTag project', () => {
    expect(password(JSON.stringify([{ name: 'Mood', type: 'text' }]), 'Spring-Study').exists()).toBe(false);
  });

  it('follows a password saved in Project Settings', async () => {
    const wrapper = shallowMount(ProjectCasesView, {
      props: { project: { id: 42, name: 'Study', description: 'A study' }, projectInputs: JSON.stringify([{ type: 'mart' }]), projectPassword: 'Old' },
    });
    wrapper.vm.handleProjectUpdate({ inputs: JSON.stringify([{ type: 'mart', projectOptions: { projectPassword: ' New ' } }]) });
    await wrapper.vm.$nextTick();
    expect(wrapper.find('[data-test="project-password"]').text()).toBe('New');
  });
});

describe('ProjectCasesView header', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
  });

  const mountView = () => shallowMount(ProjectCasesView, {
    props: { project: { id: 1, name: 'Study', description: 'A study', isEditable: true }, projectInputs: JSON.stringify([{ type: 'mart' }]) },
  });

  it('shows the download of all data in the cases bar', () => {
    const wrapper = shallowMount(ProjectCasesView, {
      props: { project: { id: 1, name: 'Study', description: 'A study', isEditable: true }, projectInputs: JSON.stringify([{ type: 'mart' }]) },
      global: { stubs: { SectionBar: false } },
    });

    expect(wrapper.find('[data-test="download-all-data"]').exists()).toBe(true);
  });

  it('offers no case creation on a MART project', () => {
    expect(mountView().find('[data-test="create-case"]').exists()).toBe(false);
  });

  it('offers case creation on a MeTag project', () => {
    const wrapper = shallowMount(ProjectCasesView, {
      props: { project: { id: 1, name: 'Study', description: 'A study', isEditable: true }, projectInputs: JSON.stringify([{ name: 'Mood', type: 'text' }]) },
    });

    expect(wrapper.find('[data-test="create-case"]').exists()).toBe(true);
  });

  it('opens the questionnaires with the one asked for in the items list', async () => {
    const wrapper = mountView();
    await wrapper.setData({ showMartQuestions: true });
    wrapper.findComponent({ name: 'MartQuestionsModal' }).vm.$emit('edit', 3);
    await wrapper.vm.$nextTick();

    expect([wrapper.vm.showQuestionnaires, wrapper.vm.openQuestionnaireId]).toEqual([true, 3]);
  });

  it('closes the items list when a questionnaire opens', async () => {
    const wrapper = mountView();
    await wrapper.setData({ showMartQuestions: true });
    wrapper.findComponent({ name: 'MartQuestionsModal' }).vm.$emit('edit', 3);
    await wrapper.vm.$nextTick();

    expect(wrapper.vm.showMartQuestions).toBe(false);
  });

  it('opens the questionnaires button without a questionnaire', async () => {
    const wrapper = mountView();
    await wrapper.setData({ openQuestionnaireId: 3 });
    await wrapper.find('[data-test="mart-questionnaires"]').trigger('click');

    expect([wrapper.vm.showQuestionnaires, wrapper.vm.openQuestionnaireId]).toEqual([true, null]);
  });
});

describe('ProjectCasesView questionnaires', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
    window.history.replaceState(null, '', '/');
  });

  const mountView = (projectInputs = JSON.stringify([{ type: 'mart' }])) => shallowMount(ProjectCasesView, {
    props: { project: { id: 1, name: 'Study', description: 'A study', isEditable: true }, projectInputs },
    // The overlay renders, so the stubbed manager inside it can be found.
    global: { stubs: { OverlayPanel: false } },
  });
  const manager = (wrapper) => wrapper.findComponent({ name: 'MartQuestionnaireManager' });

  it('offers no questionnaires button on a MeTag project', () => {
    expect(mountView(JSON.stringify([{ name: 'Mood', type: 'text' }])).find('[data-test="mart-questionnaires"]').exists()).toBe(false);
  });

  it('shows the questionnaire manager once the button is clicked', async () => {
    const wrapper = mountView();
    await wrapper.find('[data-test="mart-questionnaires"]').trigger('click');

    expect(manager(wrapper).exists()).toBe(true);
  });

  it('opens the project settings for a project just created', () => {
    window.history.replaceState(null, '', '/projects/1?settings=1');

    expect(mountView().vm.showProjectSettings).toBe(true);
  });

  it('drops the settings flag from the address once used', () => {
    window.history.replaceState(null, '', '/projects/1?settings=1');
    mountView();

    expect(window.location.search).toBe('');
  });
});

describe('ProjectCasesView row status', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
  });

  const viewFor = (projectInputs) => shallowMount(ProjectCasesView, {
    props: { project: { id: 1, name: 'Study', description: 'A study' }, projectInputs },
  });

  it("uses the server's status for a MART case without a last day", () => {
    const wrapper = viewFor(JSON.stringify([{ type: 'mart' }]));

    expect(wrapper.vm.calculateStatusFromDate({ status: 'active', last_day: 'Case not started by the user' })).toBe('active');
  });

  it('keeps a MeTag case without a last day pending', () => {
    const wrapper = viewFor(JSON.stringify([{ name: 'Mood', type: 'text' }]));

    expect(wrapper.vm.calculateStatusFromDate({ status: 'active', last_day: 'Case not started by the user' })).toBe('pending');
  });
});

// MART exports come as a workbook or as a zip of CSV files; MeTag keeps the
// workbook. MART projects speak of participants, not cases.
describe('ProjectCasesView MART export and wording', () => {
  beforeEach(() => {
    window.axios = { get: jest.fn(() => new Promise(() => {})) };
    window.open = jest.fn();
  });

  const mountView = (projectInputs) => shallowMount(ProjectCasesView, {
    props: { project: { id: 1, name: 'Study', description: 'A study', isEditable: true }, projectInputs },
    global: { stubs: { SectionBar: false } },
  });
  const mart = JSON.stringify([{ type: 'mart' }]);
  const metag = JSON.stringify([{ name: 'Mood', type: 'text' }]);

  it('asks for the format before downloading all MART data', async () => {
    const wrapper = mountView(mart);
    await wrapper.find('[data-test="download-all-data"]').trigger('click');

    expect(wrapper.find('[data-test="export-format-menu"]').exists()).toBe(true);
  });

  it('downloads MeTag data without asking', async () => {
    const wrapper = mountView(metag);
    await wrapper.find('[data-test="download-all-data"]').trigger('click');

    expect(wrapper.find('[data-test="export-format-menu"]').exists()).toBe(false);
  });

  it('asks for the format before a MART participant export', async () => {
    const wrapper = mountView(mart);
    wrapper.vm.exportCase({ id: 7 });
    await wrapper.vm.$nextTick();

    expect(wrapper.find('[data-test="export-format-menu"]').exists()).toBe(true);
  });

  it('downloads the CSV zip when CSV is chosen', async () => {
    const wrapper = mountView(mart);
    wrapper.vm.exportCase({ id: 7 });
    await wrapper.vm.$nextTick();
    await wrapper.find('[data-test="export-csv"]').trigger('click');

    expect(window.open).toHaveBeenCalledWith(expect.stringMatching(/\/cases\/7\/export\?format=csv$/), '_blank');
  });

  it('counts participants on a MART project', async () => {
    const wrapper = mountView(mart);
    await wrapper.setData({ totalCasesCount: 2 });

    expect(wrapper.vm.countLabel).toBe('2 participants');
  });
});
