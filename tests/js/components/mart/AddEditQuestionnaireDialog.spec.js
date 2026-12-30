import { mount } from '@vue/test-utils';
import AddEditQuestionnaireDialog from '@/components/mart/AddEditQuestionnaireDialog.vue';

jest.mock('@/emitter.js', () => ({ emitter: { emit: jest.fn() } }));

const { methods } = AddEditQuestionnaireDialog;

// save() and loadScheduleData() run on a plain object, so these specs cover the
// data going to and from the API without mounting the whole dialog.
function dialogWith(questions) {
  return {
    ...methods,
    isValid: true,
    isEditMode: false,
    projectId: 1,
    formData: { questionnaire_id: 1, questions },
    $emit: jest.fn(),
  };
}

// isValid on a plain object: validationErrors is a computed of its own.
function isValidFor(dialog) {
  return AddEditQuestionnaireDialog.computed.validationErrors.call(dialog).length === 0;
}

function formQuestion(fields) {
  return { itemId: 1, text: 'Question', mandatory: true, answers: [], config: {}, ...fields };
}

async function savedQuestion(fields) {
  await methods.save.call(dialogWith([formQuestion(fields)]));

  return window.axios.post.mock.calls[0][1].questions[0];
}

function loadedQuestion(backendQuestion) {
  const dialog = dialogWith([]);
  dialog.schedule = { questions: [backendQuestion] };
  methods.loadScheduleData.call(dialog);

  return dialog.formData.questions[0];
}

// Opens a saved question, lets the test change it as the researcher would,
// then saves it again.
async function savedAfterLoading(backendQuestion, change = () => {}) {
  const question = loadedQuestion(backendQuestion);
  change(question);
  await methods.save.call(dialogWith([question]));

  return window.axios.post.mock.calls[0][1].questions[0];
}

describe('AddEditQuestionnaireDialog questions', () => {
  beforeEach(() => {
    window.axios = { post: jest.fn().mockResolvedValue({}) };
  });

  describe('"other" option', () => {
    const otherQuestion = {
      type: 'radio',
      answers: ['Yes', 'No'],
      includeOtherOption: true,
    };

    it('saves a multi-line text field', async () => {
      const saved = await savedQuestion({ ...otherQuestion, otherTextType: 'textarea' });

      expect(saved.config.otherTextType).toBe('textarea');
    });

    it('saves a single-line text field', async () => {
      const saved = await savedQuestion({ ...otherQuestion, otherTextType: 'text' });

      expect(saved.config.otherTextType).toBe('text');
    });

    it('leaves the field out without an "other" option', async () => {
      const saved = await savedQuestion({
        ...otherQuestion,
        includeOtherOption: false,
        otherTextType: 'textarea',
      });

      expect(saved.config).not.toHaveProperty('otherTextType');
    });

    it('restores the field when a saved question is opened', () => {
      const question = loadedQuestion({
        type: 'one choice',
        config: { options: ['Yes', 'No'], includeOtherOption: true, otherTextType: 'textarea' },
      });

      expect(question.otherTextType).toBe('textarea');
    });

    it('defaults to a single line for questions saved before this choice existed', () => {
      const question = loadedQuestion({
        type: 'one choice',
        config: { options: ['Yes', 'No'], includeOtherOption: true },
      });

      expect(question.otherTextType).toBe('text');
    });
  });

  describe('default value', () => {
    const choiceQuestion = { type: 'radio', answers: ['Yes', 'No', 'Maybe'] };

    it('saves a range default', async () => {
      const saved = await savedQuestion({ type: 'range', defaultValue: 55 });

      expect(saved.config.defaultValue).toBe(55);
    });

    it('saves a default of 0', async () => {
      const saved = await savedQuestion({ type: 'range', defaultValue: 0 });

      expect(saved.config.defaultValue).toBe(0);
    });

    it('saves a number default', async () => {
      const saved = await savedQuestion({ type: 'number', defaultValue: 4 });

      expect(saved.config.defaultValue).toBe(4);
    });

    it('saves a text default', async () => {
      const saved = await savedQuestion({ type: 'text', defaultValue: 'Nothing yet' });

      expect(saved.config.defaultValue).toBe('Nothing yet');
    });

    it('saves a textarea default', async () => {
      const saved = await savedQuestion({ type: 'textarea', defaultValue: 'Nothing yet' });

      expect(saved.config.defaultValue).toBe('Nothing yet');
    });

    it('saves a choice default as the key of the option', async () => {
      const saved = await savedQuestion({ ...choiceQuestion, defaultValue: 'No' });

      expect(saved.config.defaultValue).toBe(1);
    });

    it('saves a multiple choice default as the key of the option', async () => {
      const saved = await savedQuestion({ ...choiceQuestion, type: 'checkbox', defaultValue: 'Maybe' });

      expect(saved.config.defaultValue).toBe(2);
    });

    it('counts option keys after blank options are dropped', async () => {
      const saved = await savedQuestion({
        ...choiceQuestion,
        answers: ['Yes', ' ', 'No'],
        defaultValue: 'No',
      });

      expect(saved.config.defaultValue).toBe(1);
    });

    it('leaves the default out when none is set', async () => {
      const saved = await savedQuestion({ type: 'range', defaultValue: '' });

      expect(saved.config).not.toHaveProperty('defaultValue');
    });

    it('leaves the default out when its option is gone', async () => {
      const saved = await savedQuestion({ ...choiceQuestion, defaultValue: 'Removed' });

      expect(saved.config).not.toHaveProperty('defaultValue');
    });

    it('leaves the default out on item types without one', async () => {
      const saved = await savedQuestion({ type: 'display', defaultValue: 'Left over' });

      expect(saved.config).not.toHaveProperty('defaultValue');
    });

    it('restores a range default when a saved question is opened', () => {
      const question = loadedQuestion({ type: 'range', config: { defaultValue: 55 } });

      expect(question.defaultValue).toBe(55);
    });

    it('restores a default of 0', () => {
      const question = loadedQuestion({ type: 'range', config: { defaultValue: 0 } });

      expect(question.defaultValue).toBe(0);
    });

    it('restores a choice default as the text of the option', () => {
      const question = loadedQuestion({
        type: 'one choice',
        config: { options: ['Yes', 'No'], defaultValue: 1 },
      });

      expect(question.defaultValue).toBe('No');
    });

    it('restores a default on the first option', () => {
      const question = loadedQuestion({
        type: 'one choice',
        config: { options: ['Yes', 'No'], defaultValue: 0 },
      });

      expect(question.defaultValue).toBe('Yes');
    });

    it('is empty for questions saved without a default', () => {
      const question = loadedQuestion({ type: 'one choice', config: { options: ['Yes', 'No'] } });

      expect(question.defaultValue).toBe('');
    });

    it('is cleared when the question type changes', async () => {
      const wrapper = mount(AddEditQuestionnaireDialog, {
        props: { projectId: 1, nextQuestionnaireId: 1 },
        global: { stubs: { SchedulePreview: true } },
      });
      wrapper.vm.addQuestion();
      Object.assign(wrapper.vm.formData.questions[0], { type: 'text', defaultValue: 'Nothing yet' });
      await wrapper.vm.$nextTick();

      const typeSelect = wrapper.findAll('select').find(select => select.find('option[value="display"]').exists());
      await typeSelect.setValue('range');

      expect(wrapper.vm.formData.questions[0].defaultValue).toBe('');
    });
  });

  describe('range values', () => {
    const rangeValuesQuestion = { type: 'rangeValues', answers: ['Low', 'Mid', 'High'] };

    function questionError(fields) {
      return methods.hasQuestionError.call(dialogWith([formQuestion(fields)]), 0);
    }

    // isEditMode skips the schedule fields, so only the question is checked.
    function formIsValid(fields) {
      return isValidFor({
        ...dialogWith([formQuestion(fields)]),
        isEditMode: true,
      });
    }

    it('saves as the range values type', async () => {
      const saved = await savedQuestion(rangeValuesQuestion);

      expect(saved.type).toBe('range values');
    });

    // A slider has a step for every label, so a blank label is a step too.
    it('keeps blank labels as empty steps, in order', async () => {
      const saved = await savedQuestion({ ...rangeValuesQuestion, answers: ['gar nicht', '', ' ', '', 'sehr'] });

      expect(saved.config.options).toEqual(['gar nicht', '', '', '', 'sehr']);
    });

    // The form holds the default's position, so repeated labels can't mix it up.
    it('saves the default as its position', async () => {
      const saved = await savedQuestion({ ...rangeValuesQuestion, defaultValue: 1 });

      expect(saved.config.defaultValue).toBe(1);
    });

    it('saves a default on the first step as 0', async () => {
      const saved = await savedQuestion({ ...rangeValuesQuestion, defaultValue: 0 });

      expect(saved.config.defaultValue).toBe(0);
    });

    it('saves a default on a repeated label at its own position', async () => {
      const saved = await savedQuestion({ ...rangeValuesQuestion, answers: ['-', '-', '-'], defaultValue: 2 });

      expect(saved.config.defaultValue).toBe(2);
    });

    it('saves a default on a blank step', async () => {
      const saved = await savedQuestion({ ...rangeValuesQuestion, answers: ['gar nicht', '', 'sehr'], defaultValue: 1 });

      expect(saved.config.defaultValue).toBe(1);
    });

    // removeOption changes the answers in place, so each test has its own list.
    function afterRemovingStep(defaultValue, removedIndex) {
      const dialog = dialogWith([formQuestion({ type: 'rangeValues', answers: ['Low', 'Mid', 'High'], defaultValue })]);
      methods.removeOption.call(dialog, 0, removedIndex);

      return dialog.formData.questions[0].defaultValue;
    }

    it('moves the default with its step when an earlier step is removed', () => {
      expect(afterRemovingStep(2, 0)).toBe(1);
    });

    it('clears the default when its step is removed', () => {
      expect(afterRemovingStep(1, 1)).toBe('');
    });

    it('keeps the default when a later step is removed', () => {
      expect(afterRemovingStep(0, 2)).toBe(0);
    });

    it('leaves the default out when none is set', async () => {
      const saved = await savedQuestion({ ...rangeValuesQuestion, defaultValue: '' });

      expect(saved.config).not.toHaveProperty('defaultValue');
    });

    it('saves no "other" option', async () => {
      const saved = await savedQuestion({
        ...rangeValuesQuestion,
        includeOtherOption: true,
        otherOptionLabel: 'Something else',
        otherTextType: 'text',
      });

      expect(saved.config).toEqual({ options: ['Low', 'Mid', 'High'] });
    });

    it('saves no jump', async () => {
      const saved = await savedQuestion({ ...rangeValuesQuestion, useJump: true, jumpCondition: 1, jumpOver: 1 });

      expect(saved.config).not.toHaveProperty('jump');
    });

    it('restores the type when a saved question is opened', () => {
      const question = loadedQuestion({ type: 'range values', config: { options: ['Low', 'Mid'] } });

      expect(question.type).toBe('rangeValues');
    });

    it('restores the labels', () => {
      const question = loadedQuestion({ type: 'range values', config: { options: ['Low', 'Mid', 'High'] } });

      expect(question.answers).toEqual(['Low', 'Mid', 'High']);
    });

    it('restores the default as its position', () => {
      const question = loadedQuestion({
        type: 'range values',
        config: { options: ['-', '-', '-'], defaultValue: 2 },
      });

      expect(question.defaultValue).toBe(2);
    });

    it('restores a default on the first step', () => {
      const question = loadedQuestion({
        type: 'range values',
        config: { options: ['Low', 'High'], defaultValue: 0 },
      });

      expect(question.defaultValue).toBe(0);
    });

    // Laravel turns an empty string into null, so a blank label comes back as null.
    it('restores blank labels as empty steps', () => {
      const question = loadedQuestion({ type: 'range values', config: { options: ['gar nicht', null, 'sehr'] } });

      expect(question.answers).toEqual(['gar nicht', '', 'sehr']);
    });

    it('marks a question with fewer than 2 steps', () => {
      expect(questionError({ ...rangeValuesQuestion, answers: ['Only'] })).toBe(true);
    });

    it('cannot be saved with fewer than 2 steps', () => {
      expect(formIsValid({ ...rangeValuesQuestion, answers: ['Only'] })).toBe(false);
    });

    it('can be saved with 2 labels', () => {
      expect(formIsValid({ ...rangeValuesQuestion, answers: ['Low', 'High'] })).toBe(true);
    });

    it('counts a blank label as a step', () => {
      expect(formIsValid({ ...rangeValuesQuestion, answers: ['gar nicht', ''] })).toBe(true);
    });

    it('does not mark a question whose second step is blank', () => {
      expect(questionError({ ...rangeValuesQuestion, answers: ['gar nicht', ' '] })).toBe(false);
    });

    it('offers every step as a default, blank ones too', async () => {
      const wrapper = mount(AddEditQuestionnaireDialog, {
        props: { projectId: 1, nextQuestionnaireId: 1 },
        global: { stubs: { SchedulePreview: true } },
      });
      wrapper.vm.addQuestion();
      Object.assign(wrapper.vm.formData.questions[0], { ...rangeValuesQuestion, answers: ['-', '', '-'] });
      await wrapper.vm.$nextTick();

      const defaultSelect = wrapper.findAll('select').find(select => select.text().includes('No default'));

      expect(defaultSelect.findAll('option').map(option => option.element.value)).toEqual(['', '0', '1', '2']);
    });

    it('shows the labels without randomize or "other" options', async () => {
      const wrapper = mount(AddEditQuestionnaireDialog, {
        props: { projectId: 1, nextQuestionnaireId: 1 },
        global: { stubs: { SchedulePreview: true } },
      });
      wrapper.vm.addQuestion();
      Object.assign(wrapper.vm.formData.questions[0], { ...rangeValuesQuestion });
      await wrapper.vm.$nextTick();

      expect(wrapper.findAll('input[type="text"]').map(input => input.element.value)).toEqual(
        expect.arrayContaining(['Low', 'Mid', 'High']),
      );
      expect(wrapper.find('#randomize-answers-0').exists()).toBe(false);
      expect(wrapper.find('#include-other-0').exists()).toBe(false);
    });
  });

  describe.each([
    ['audioUpload', 'audio', 'audioUploadOptions', 'maxAudioLength', 'An audio upload', 'Maximum audio length'],
    ['videoUpload', 'video', 'videoUploadOptions', 'maxVideoLength', 'A video upload', 'Maximum video length'],
  ])('%s limits', (type, storedType, key, lengthKey, sizeSubject, lengthSubject) => {
    const sizeMessage = `Item 1: ${sizeSubject} maximum file size must be between 1 and 50 MB.`;
    const lengthMessage = `Item 1: ${lengthSubject} must be at least 1 second.`;

    function uploadQuestion(options) {
      return { type, config: { [key]: options } };
    }

    function issuesFor(options) {
      return AddEditQuestionnaireDialog.computed.validationErrors.call(dialogWith([formQuestion(uploadQuestion(options))]))
        .filter(message => message.startsWith('Item 1'));
    }

    it('saves set limits as numbers', async () => {
      const saved = await savedQuestion(uploadQuestion({ allowFileSelection: true, maxFileSize: '2.5', [lengthKey]: '60' }));

      expect(saved.config).toEqual({ [key]: { allowFileSelection: true, maxFileSize: 2.5, [lengthKey]: 60 } });
    });

    it('leaves out unset limits', async () => {
      const saved = await savedQuestion(uploadQuestion({ allowFileSelection: false, maxFileSize: '', [lengthKey]: null }));

      expect(saved.config).toEqual({ [key]: { allowFileSelection: false } });
    });

    it('saves only the gallery setting when another type is switched to it', async () => {
      const saved = await savedAfterLoading({ type: 'text', config: {} }, question => {
        question.type = type;
      });

      expect(saved.config).toEqual({ [key]: { allowFileSelection: false } });
    });

    it('keeps its options when opened and saved', async () => {
      const config = { [key]: { allowFileSelection: true, maxFileSize: 10, [lengthKey]: 30 } };

      const saved = await savedAfterLoading({ type: storedType, config });

      expect(saved.config).toEqual(config);
    });

    it('opens options saved as null and saves them without the limits', async () => {
      const config = { [key]: { allowFileSelection: true, maxFileSize: null, [lengthKey]: null } };

      const saved = await savedAfterLoading({ type: storedType, config });

      expect(saved.config).toEqual({ [key]: { allowFileSelection: true } });
    });

    it('drops a limit that is cleared', async () => {
      const config = { [key]: { allowFileSelection: true, maxFileSize: 10, [lengthKey]: 30 } };

      const saved = await savedAfterLoading({ type: storedType, config }, question => {
        question.config[key].maxFileSize = '';
        question.config[key][lengthKey] = '';
      });

      expect(saved.config).toEqual({ [key]: { allowFileSelection: true } });
    });

    it.each([0, 51])('refuses a file size of %s MB', size => {
      expect(issuesFor({ maxFileSize: size })).toEqual([sizeMessage]);
    });

    it.each([0, -1])('refuses a length of %s seconds', length => {
      expect(issuesFor({ [lengthKey]: length })).toEqual([lengthMessage]);
    });

    it.each([1, 2.5, 50])('takes a file size of %s MB', size => {
      expect(issuesFor({ maxFileSize: size })).toEqual([]);
    });

    it.each([1, 60])('takes a length of %s seconds', length => {
      expect(issuesFor({ [lengthKey]: length })).toEqual([]);
    });

    it('takes blank limits', () => {
      expect(issuesFor({ maxFileSize: '', [lengthKey]: null })).toEqual([]);
    });

    it('shows the errors under the inputs', async () => {
      const wrapper = mount(AddEditQuestionnaireDialog, {
        props: { projectId: 1, nextQuestionnaireId: 1 },
        global: { stubs: { SchedulePreview: true } },
      });
      wrapper.vm.addQuestion();
      wrapper.vm.formData.questions[0].type = type;
      Object.assign(wrapper.vm.formData.questions[0].config[key], { maxFileSize: 51, [lengthKey]: 0 });
      await wrapper.vm.$nextTick();

      const errors = wrapper.findAll('p.text-red-600').map(error => error.text());

      expect(errors).toEqual(expect.arrayContaining([sizeMessage, lengthMessage].map(message => message.replace('Item 1: ', ''))));
    });
  });

  describe('file upload', () => {
    // The extensions whose real files MartFileUploadTest uploads. No .svg: an
    // inline SVG can run script on our origin.
    const SERVER_FORMATS = [
      '.jpg', '.jpeg', '.png', '.gif', '.webp', '.heic', '.heif',
      '.pdf',
      '.mp4', '.mov', '.webm', '.3gp', '.avi',
      '.mp3', '.m4a', '.ogg', '.flac', '.wav', '.aac',
    ];

    function fileQuestion(fileUploadOptions = {}) {
      return {
        type: 'fileUpload',
        config: { fileUploadOptions: { maxFileSize: 20, allowedFormats: ['.jpg', '.pdf'], ...fileUploadOptions } },
      };
    }

    function questionError(fields) {
      return methods.hasQuestionError.call(dialogWith([formQuestion(fields)]), 0);
    }

    // isEditMode skips the schedule fields, so only the question is checked.
    function formIsValid(fields) {
      return isValidFor({
        ...dialogWith([formQuestion(fields)]),
        isEditMode: true,
      });
    }

    it('saves as the file type', async () => {
      const saved = await savedQuestion(fileQuestion());

      expect(saved.type).toBe('file');
    });

    it('saves the size and the formats as fileUploadOptions', async () => {
      const saved = await savedQuestion(fileQuestion());

      expect(saved.config).toEqual({ fileUploadOptions: { maxFileSize: 20, allowedFormats: ['.jpg', '.pdf'] } });
    });

    it('saves the formats in the order of the list', async () => {
      const saved = await savedQuestion(fileQuestion({ allowedFormats: ['.pdf', '.mp4', '.jpg'] }));

      expect(saved.config.fileUploadOptions.allowedFormats).toEqual(['.jpg', '.pdf', '.mp4']);
    });

    it('drops a saved format the server does not take', async () => {
      const saved = await savedQuestion(fileQuestion({ allowedFormats: ['.jpg', '.svg'] }));

      expect(saved.config.fileUploadOptions.allowedFormats).toEqual(['.jpg']);
    });

    it('restores the type when a saved question is opened', () => {
      const question = loadedQuestion({ type: 'file', config: fileQuestion().config });

      expect(question.type).toBe('fileUpload');
    });

    it('restores the size and the formats', () => {
      const question = loadedQuestion({ type: 'file', config: fileQuestion().config });

      expect(question.config.fileUploadOptions).toEqual({ maxFileSize: 20, allowedFormats: ['.jpg', '.pdf'] });
    });

    it('starts a new question at 20 MB with every format ticked', () => {
      const dialog = dialogWith([]);
      methods.addQuestion.call(dialog);

      expect(dialog.formData.questions[0].config.fileUploadOptions).toEqual({
        maxFileSize: 20,
        allowedFormats: SERVER_FORMATS,
      });
    });

    it('offers exactly the formats the server takes', async () => {
      const wrapper = mount(AddEditQuestionnaireDialog, {
        props: { projectId: 1, nextQuestionnaireId: 1 },
        global: { stubs: { SchedulePreview: true } },
      });
      wrapper.vm.addQuestion();
      wrapper.vm.formData.questions[0].type = 'fileUpload';
      await wrapper.vm.$nextTick();

      const offered = wrapper.findAll('input[type="checkbox"]')
        .map(input => input.element.value)
        .filter(value => value.startsWith('.'));

      expect(offered).toEqual(SERVER_FORMATS);
    });

    it('marks a question without a format', () => {
      expect(questionError(fileQuestion({ allowedFormats: [] }))).toBe(true);
    });

    it('marks a question without a size', () => {
      expect(questionError(fileQuestion({ maxFileSize: '' }))).toBe(true);
    });

    it('marks a size over 50 MB', () => {
      expect(questionError(fileQuestion({ maxFileSize: 51 }))).toBe(true);
    });

    it('marks a size under 1 MB', () => {
      expect(questionError(fileQuestion({ maxFileSize: 0 }))).toBe(true);
    });

    it('does not mark a question with a size of 50 MB and one format', () => {
      expect(questionError(fileQuestion({ maxFileSize: 50, allowedFormats: ['.pdf'] }))).toBe(false);
    });

    it('cannot be saved without a format', () => {
      expect(formIsValid(fileQuestion({ allowedFormats: [] }))).toBe(false);
    });

    it('cannot be saved with only a format the server does not take', () => {
      expect(formIsValid(fileQuestion({ allowedFormats: ['.svg'] }))).toBe(false);
    });

    it('can be saved with a size and a format', () => {
      expect(formIsValid(fileQuestion())).toBe(true);
    });

    // The server takes a size saved as text and formats in another spelling,
    // so a question saved like that has to open without errors.
    describe('saved in another spelling', () => {
      const backendQuestion = {
        text: 'Upload your screenshot',
        type: 'file',
        config: { fileUploadOptions: { maxFileSize: '20', allowedFormats: ['PDF', 'jpg'] } },
      };

      it('opens with the size as a number', () => {
        expect(loadedQuestion(backendQuestion).config.fileUploadOptions.maxFileSize).toBe(20);
      });

      it('opens with each format as the list writes it', () => {
        expect(loadedQuestion(backendQuestion).config.fileUploadOptions.allowedFormats).toEqual(['.pdf', '.jpg']);
      });

      it('shows the size and ticks its formats', async () => {
        const wrapper = mount(AddEditQuestionnaireDialog, {
          props: { projectId: 1, nextQuestionnaireId: 1, schedule: { id: 7, questions: [backendQuestion] } },
          global: { stubs: { SchedulePreview: true } },
        });
        await wrapper.vm.$nextTick();

        const ticked = wrapper.findAll('input[type="checkbox"]')
          .filter(input => input.element.value.startsWith('.') && input.element.checked)
          .map(input => input.element.value);

        expect([wrapper.find('#file_max_size_0').element.value, ticked]).toEqual(['20', ['.jpg', '.pdf']]);
      });

      it('has no question error', () => {
        const dialog = dialogWith([loadedQuestion(backendQuestion)]);

        expect(methods.hasQuestionError.call(dialog, 0)).toBe(false);
      });

      it('saves the size as a number and the formats in list order', async () => {
        const saved = await savedAfterLoading(backendQuestion);

        expect(saved.config.fileUploadOptions).toEqual({ maxFileSize: 20, allowedFormats: ['.jpg', '.pdf'] });
      });
    });

    it('keeps its options when opened and saved', async () => {
      const config = { fileUploadOptions: { maxFileSize: 10, allowedFormats: ['.png', '.mp4', '.flac'] } };

      const saved = await savedAfterLoading({ type: 'file', config });

      expect(saved.config).toEqual(config);
    });

    it('starts at 20 MB with every format when another type is switched to it', async () => {
      const saved = await savedAfterLoading({ type: 'text', config: {} }, question => {
        question.type = 'fileUpload';
      });

      expect(saved.config).toEqual({ fileUploadOptions: { maxFileSize: 20, allowedFormats: SERVER_FORMATS } });
    });

    it('drops its options when switched to another type', async () => {
      const saved = await savedAfterLoading({ type: 'file', config: fileQuestion().config }, question => {
        question.type = 'text';
      });

      expect(saved.config).not.toHaveProperty('fileUploadOptions');
    });

    it('shows its options when a new question is switched to it', async () => {
      const wrapper = mount(AddEditQuestionnaireDialog, {
        props: { projectId: 1, nextQuestionnaireId: 1 },
        global: { stubs: { SchedulePreview: true } },
      });
      wrapper.vm.addQuestion();
      await wrapper.vm.$nextTick();

      const typeSelect = wrapper.findAll('select').find(select => select.find('option[value="fileUpload"]').exists());
      await typeSelect.setValue('fileUpload');

      expect(wrapper.find('#file_max_size_0').element.value).toBe('20');
    });

    it('hides its options when switched to another type', async () => {
      const wrapper = mount(AddEditQuestionnaireDialog, {
        props: { projectId: 1, nextQuestionnaireId: 1 },
        global: { stubs: { SchedulePreview: true } },
      });
      wrapper.vm.addQuestion();
      wrapper.vm.formData.questions[0].type = 'fileUpload';
      await wrapper.vm.$nextTick();

      const typeSelect = wrapper.findAll('select').find(select => select.find('option[value="fileUpload"]').exists());
      await typeSelect.setValue('text');

      expect(wrapper.find('#file_max_size_0').exists()).toBe(false);
    });
  });

  // Directus shows a choice's options, disabled, on a text-only item. The app
  // greys out the options of an item without an itemId and sends no answer.
  describe('display item with answer options', () => {
    const displayQuestion = { type: 'display', displaySelection: 'checkbox', answers: ['Option 1', 'Option 2'] };

    function questionError(fields) {
      return methods.hasQuestionError.call(dialogWith([formQuestion(fields)]), 0);
    }

    // isEditMode skips the schedule fields, so only the question is checked.
    function formIsValid(fields) {
      return isValidFor({
        ...dialogWith([formQuestion(fields)]),
        isEditMode: true,
      });
    }

    function mountedWith(fields) {
      const wrapper = mount(AddEditQuestionnaireDialog, {
        props: { projectId: 1, nextQuestionnaireId: 1 },
        global: { stubs: { SchedulePreview: true } },
      });
      wrapper.vm.addQuestion();
      Object.assign(wrapper.vm.formData.questions[0], fields);

      return wrapper;
    }

    it('saves as a display item with the selection and its options', async () => {
      const saved = await savedQuestion(displayQuestion);

      expect([saved.type, saved.config]).toEqual([
        'display',
        { displaySelection: 'checkbox', options: ['Option 1', 'Option 2'] },
      ]);
    });

    it('saves an "other" option like a choice', async () => {
      const saved = await savedQuestion({
        ...displayQuestion,
        includeOtherOption: true,
        otherTextType: 'textarea',
        otherOptionLabel: 'etwas anders',
      });

      expect(saved.config).toEqual({
        displaySelection: 'checkbox',
        options: ['Option 1', 'Option 2'],
        includeOtherOption: true,
        otherTextType: 'textarea',
        otherOptionLabel: 'etwas anders',
      });
    });

    it('saves no randomize, default or jump', async () => {
      const saved = await savedQuestion({
        ...displayQuestion,
        displaySelection: 'radio',
        randomizeAnswers: true,
        defaultValue: 'Option 1',
        useJump: true,
        jumpCondition: 1,
        jumpOver: 1,
      });

      expect(saved.config).toEqual({ displaySelection: 'radio', options: ['Option 1', 'Option 2'] });
    });

    // The server refuses every submit for a display item marked mandatory,
    // because the app never answers one.
    it('is saved as not mandatory', async () => {
      const saved = await savedQuestion({ ...displayQuestion, mandatory: true });

      expect(saved.mandatory).toBe(false);
    });

    it('saves a display item opened as mandatory as not mandatory', async () => {
      const saved = await savedAfterLoading({ type: 'display', is_mandatory: true, config: {} });

      expect(saved.mandatory).toBe(false);
    });

    it('saves a plain display item when switched off', async () => {
      const saved = await savedQuestion({ ...displayQuestion, displaySelection: '', includeOtherOption: true });

      expect(saved.config).toEqual({});
    });

    it('restores the selection and its options when a saved question is opened', () => {
      const question = loadedQuestion({
        type: 'display',
        config: { displaySelection: 'radio', options: ['Yes', 'No'], includeOtherOption: true, otherTextType: 'textarea' },
      });

      expect([question.type, question.displaySelection, question.answers, question.includeOtherOption, question.otherTextType])
        .toEqual(['display', 'radio', ['Yes', 'No'], true, 'textarea']);
    });

    it('keeps its config when opened and saved', async () => {
      const config = {
        displaySelection: 'checkbox',
        options: ['Option 1', 'Option 2'],
        includeOtherOption: true,
        otherTextType: 'textarea',
        otherOptionLabel: 'etwas anders',
      };

      const saved = await savedAfterLoading({ type: 'display', is_mandatory: false, config });

      expect(saved.config).toEqual(config);
    });

    it('opens a plain display item switched off', () => {
      expect(loadedQuestion({ type: 'display', config: {} }).displaySelection).toBe('');
    });

    it('marks a question with fewer than 2 options', () => {
      expect(questionError({ ...displayQuestion, answers: ['Only'] })).toBe(true);
    });

    it('cannot be saved with fewer than 2 options', () => {
      expect(formIsValid({ ...displayQuestion, answers: ['Only'] })).toBe(false);
    });

    it('does not count a blank option', () => {
      expect(formIsValid({ ...displayQuestion, answers: ['Option 1', ' '] })).toBe(false);
    });

    it('can be saved with 2 options', () => {
      expect(formIsValid(displayQuestion)).toBe(true);
    });

    it('can be saved switched off without options', () => {
      expect(formIsValid({ type: 'display', displaySelection: '', answers: [] })).toBe(true);
    });

    it('shows the options and "other", without randomize, default or jump', async () => {
      const wrapper = mountedWith(displayQuestion);
      await wrapper.vm.$nextTick();

      expect({
        options: wrapper.findAll('input[type="text"]').map(input => input.element.value),
        other: wrapper.find('#include-other-0').exists(),
        randomize: wrapper.find('#randomize-answers-0').exists(),
        defaultValue: wrapper.findAll('select').some(select => select.text().includes('No default')),
        jump: wrapper.find('#use-jump-0').exists(),
      }).toEqual({
        options: expect.arrayContaining(['Option 1', 'Option 2']),
        other: true,
        randomize: false,
        defaultValue: false,
        jump: false,
      });
    });

    it('shows no options until switched on', async () => {
      const wrapper = mountedWith({ type: 'display', answers: ['Option 1', 'Option 2'] });
      await wrapper.vm.$nextTick();

      expect(wrapper.find('#include-other-0').exists()).toBe(false);
    });

    it('starts as single choice when switched on', async () => {
      const wrapper = mountedWith({ type: 'display' });
      await wrapper.setData({ showDisplaySelectionSetting: true });

      await wrapper.find('#display-selection-0').setValue(true);

      expect(wrapper.vm.formData.questions[0].displaySelection).toBe('radio');
    });

    it('offers single and multiple choice', async () => {
      const wrapper = mountedWith(displayQuestion);
      await wrapper.setData({ showDisplaySelectionSetting: true });

      const offered = wrapper.find('#display-selection-type-0').findAll('option').map(option => option.element.value);

      expect(offered).toEqual(['radio', 'checkbox']);
    });

    it('hides the answering options setting by default', async () => {
      const wrapper = mountedWith({ type: 'display' });
      await wrapper.vm.$nextTick();

      expect(wrapper.find('#display-selection-0').exists()).toBe(false);
    });

    it('is not offered on other types', async () => {
      const wrapper = mountedWith({ type: 'radio', answers: ['Yes', 'No'] });
      await wrapper.vm.$nextTick();

      expect(wrapper.find('#display-selection-0').exists()).toBe(false);
    });

    // A plain display item has no scale, so a timer would never reach the app.
    describe('timer', () => {
      const timer = { useTimer: true, timerSeconds: 10, showCountdown: true };

      it('is hidden for a plain display item', async () => {
        const wrapper = mountedWith({ type: 'display' });
        await wrapper.vm.$nextTick();

        expect(wrapper.find('#use-timer-0').exists()).toBe(false);
      });

      it('is shown once answer options are shown', async () => {
        const wrapper = mountedWith(displayQuestion);
        await wrapper.vm.$nextTick();

        expect(wrapper.find('#use-timer-0').exists()).toBe(true);
      });

      it('is not saved for a plain display item', async () => {
        const saved = await savedQuestion({ ...displayQuestion, ...timer, displaySelection: '' });

        expect(saved.config).not.toHaveProperty('timer');
      });

      it('is saved for a display item with answer options', async () => {
        const saved = await savedQuestion({ ...displayQuestion, ...timer });

        expect(saved.config.timer).toEqual({ time: 10, showCountdown: true });
      });
    });
  });

  // The app only shuffles radio and checkbox options.
  describe('randomize answers', () => {
    it('is saved for single choice', async () => {
      const saved = await savedQuestion({ type: 'radio', answers: ['Yes', 'No'], randomizeAnswers: true });

      expect(saved.config.randomizeAnswers).toBe(true);
    });

    it('is saved for multiple choice', async () => {
      const saved = await savedQuestion({ type: 'checkbox', answers: ['Yes', 'No'], randomizeAnswers: true });

      expect(saved.config.randomizeAnswers).toBe(true);
    });

    it('is left out for a slider with labels, where it has no checkbox', async () => {
      const saved = await savedQuestion({ type: 'rangeValues', answers: ['Low', 'High'], randomizeAnswers: true });

      expect(saved.config).not.toHaveProperty('randomizeAnswers');
    });

    it('is left out for types without options', async () => {
      const saved = await savedQuestion({ type: 'text', randomizeAnswers: true });

      expect(saved.config).not.toHaveProperty('randomizeAnswers');
    });
  });

  // config keeps the option's key. The API adds 1, which gives the option number.
  describe('jump', () => {
    const jumpQuestion = { type: 'radio', answers: ['Yes', 'No'], useJump: true, jumpOver: 1 };

    it('saves the first option as key 0', async () => {
      const saved = await savedQuestion({ ...jumpQuestion, jumpCondition: 1 });

      expect(saved.config.jump.jumpCondition).toBe('0');
    });

    it('saves a later option as its key', async () => {
      const saved = await savedQuestion({ ...jumpQuestion, jumpCondition: 2 });

      expect(saved.config.jump.jumpCondition).toBe('1');
    });

    it('restores the option number when a saved question is opened', () => {
      const question = loadedQuestion({
        type: 'one choice',
        config: { options: ['Yes', 'No'], jump: { jumpCondition: '1', jumpOver: 1 } },
      });

      expect(question.jumpCondition).toBe(2);
    });

    const jumpTooFar = 'Item 1: A jump must leave at least one item after it.';

    // The first item is a filter followed by itemCount - 1 more items.
    function dialogWithFilter(jumpOver, itemCount) {
      const wrapper = mountedWithQuestion({ type: 'radio', answers: ['Yes', 'No'], useJump: true, jumpCondition: 1, jumpOver });
      for (let i = 1; i < itemCount; i++) wrapper.vm.addQuestion();

      return wrapper;
    }

    it('accepts a jump over all remaining items but one', () => {
      expect(dialogWithFilter(2, 4).vm.validationErrors).not.toContain(jumpTooFar);
    });

    it('refuses a jump over all remaining items', () => {
      expect(dialogWithFilter(3, 4).vm.validationErrors).toContain(jumpTooFar);
    });

    it('refuses a jump that became too long when a later item was removed', async () => {
      const wrapper = dialogWithFilter(2, 4);
      wrapper.vm.formData.questions.pop();

      expect(wrapper.vm.validationErrors).toContain(jumpTooFar);
    });

    it('limits the jump input to the items that can be skipped', async () => {
      const wrapper = dialogWithFilter(1, 4);
      await wrapper.vm.$nextTick();

      expect(wrapper.find('input[min="1"][max="2"]').exists()).toBe(true);
    });

    it('does not offer the filter on the second to last item', async () => {
      const wrapper = dialogWithFilter(1, 3);
      Object.assign(wrapper.vm.formData.questions[1], { type: 'radio', answers: ['Yes', 'No'], useJump: false });
      await wrapper.vm.$nextTick();

      expect(wrapper.find('#use-jump-1').attributes('disabled')).toBeDefined();
    });
  });

  function mountedWithQuestion(fields) {
    const wrapper = mount(AddEditQuestionnaireDialog, {
      props: { projectId: 1, nextQuestionnaireId: 1 },
      global: { stubs: { SchedulePreview: true } },
    });
    wrapper.vm.addQuestion();
    Object.assign(wrapper.vm.formData.questions[0], fields);

    return wrapper;
  }

  // The app shows the poster on a video file until it plays.
  describe('photo gallery selection', () => {
    it('is on for a new question', () => {
      const dialog = dialogWith([]);
      methods.addQuestion.call(dialog);

      expect(dialog.formData.questions[0].config.photoUploadOptions.allowFileSelection).toBe(true);
    });

    it('is on for a saved photo question without the setting', () => {
      const question = loadedQuestion({ type: 'photo', config: {} });

      expect(question.config.photoUploadOptions.allowFileSelection).toBe(true);
    });

    it('stays off when saved off', () => {
      const question = loadedQuestion({ type: 'photo', config: { photoUploadOptions: { allowFileSelection: false } } });

      expect(question.config.photoUploadOptions.allowFileSelection).toBe(false);
    });
  });

  describe('poster image', () => {
    const posterUrl = 'https://example.test/poster.jpg';
    const videoQuestion = { type: 'text', videoUrl: 'https://example.test/video.mp4' };

    it('is saved with a video', async () => {
      const saved = await savedQuestion({ ...videoQuestion, posterUrl });

      expect(saved.config.posterUrl).toBe(posterUrl);
    });

    it('is left out when empty', async () => {
      const saved = await savedQuestion({ ...videoQuestion, posterUrl: '' });

      expect(saved.config).not.toHaveProperty('posterUrl');
    });

    it('is left out without a video', async () => {
      const saved = await savedQuestion({ ...videoQuestion, videoUrl: '', posterUrl });

      expect(saved.config).not.toHaveProperty('posterUrl');
    });

    it('starts empty on a new question', () => {
      const dialog = dialogWith([]);
      methods.addQuestion.call(dialog);

      expect(dialog.formData.questions[0].posterUrl).toBe('');
    });

    it('is restored when a saved question is opened', () => {
      const question = loadedQuestion({ type: 'text', video_url: videoQuestion.videoUrl, config: { posterUrl } });

      expect(question.posterUrl).toBe(posterUrl);
    });

    it('is empty for a question saved without one', () => {
      expect(loadedQuestion({ type: 'text', config: {} }).posterUrl).toBe('');
    });

    it('is kept when opened and saved', async () => {
      const saved = await savedAfterLoading({ type: 'text', video_url: videoQuestion.videoUrl, config: { posterUrl } });

      expect(saved.config).toEqual({ posterUrl });
    });

    it('is dropped when the video is cleared', async () => {
      const saved = await savedAfterLoading(
        { type: 'text', video_url: videoQuestion.videoUrl, config: { posterUrl } },
        question => { question.videoUrl = ''; },
      );

      expect(saved.config).not.toHaveProperty('posterUrl');
    });

    it('is offered with a video', async () => {
      const wrapper = mountedWithQuestion(videoQuestion);
      await wrapper.vm.$nextTick();

      expect(wrapper.find('#poster-url-0').exists()).toBe(true);
    });

    it('is not offered without a video', async () => {
      const wrapper = mountedWithQuestion({ type: 'text' });
      await wrapper.vm.$nextTick();

      expect(wrapper.find('#poster-url-0').exists()).toBe(false);
    });
  });

  // None, a random position or a randomization group: the app ignores the
  // random position of an item in a group, so only one is saved.
  describe('randomization', () => {
    it('saves the random position for the position choice', async () => {
      const saved = await savedQuestion({ type: 'text', randomizationMode: 'position', randomPositionWithinQuestionnaire: true });

      expect(saved.config).toEqual({ randomPositionWithinQuestionnaire: true });
    });

    it('saves the group for the group choice', async () => {
      const saved = await savedQuestion({ type: 'text', randomizationMode: 'group', randomizationGroupId: 2 });

      expect(saved.config).toEqual({ randomizationGroupId: 2 });
    });

    it('saves neither for no randomization', async () => {
      const saved = await savedQuestion({ type: 'text', randomizationMode: 'none', randomizationGroupId: 2, randomPositionWithinQuestionnaire: true });

      expect(saved.config).toEqual({});
    });

    it('starts with no randomization on a new question', () => {
      const dialog = dialogWith([]);
      methods.addQuestion.call(dialog);

      expect(dialog.formData.questions[0].randomizationMode).toBe('none');
    });

    it('opens a saved random position as the position choice', () => {
      const question = loadedQuestion({ type: 'text', config: { randomPositionWithinQuestionnaire: true } });

      expect(question.randomizationMode).toBe('position');
    });

    it('opens a saved group as the group choice', () => {
      expect(loadedQuestion({ type: 'text', config: { randomizationGroupId: 3 } }).randomizationMode).toBe('group');
    });

    it('opens a question saved with both as the group choice', () => {
      const question = loadedQuestion({ type: 'text', config: { randomizationGroupId: 3, randomPositionWithinQuestionnaire: true } });

      expect(question.randomizationMode).toBe('group');
    });

    it('opens a question saved without either as no randomization', () => {
      expect(loadedQuestion({ type: 'text', config: {} }).randomizationMode).toBe('none');
    });

    it('keeps the random position when opened and saved', async () => {
      const saved = await savedAfterLoading({ type: 'text', config: { randomPositionWithinQuestionnaire: true } });

      expect(saved.config).toEqual({ randomPositionWithinQuestionnaire: true });
    });

    it('clears the group when the position is chosen in the form', async () => {
      const wrapper = mountedWithQuestion({ type: 'text', randomizationMode: 'group', randomizationGroupId: 2 });
      await wrapper.vm.$nextTick();

      await wrapper.find('#randomization-position-0').setValue();

      expect(wrapper.vm.formData.questions[0].randomizationGroupId).toBe(null);
    });

    it('sets the random position when the position is chosen in the form', async () => {
      const wrapper = mountedWithQuestion({ type: 'text' });
      await wrapper.vm.$nextTick();

      await wrapper.find('#randomization-position-0').setValue();

      expect(wrapper.vm.formData.questions[0].randomPositionWithinQuestionnaire).toBe(true);
    });

    it('clears the random position when the group is chosen in the form', async () => {
      const wrapper = mountedWithQuestion({ type: 'text', randomizationMode: 'position', randomPositionWithinQuestionnaire: true });
      await wrapper.vm.$nextTick();

      await wrapper.find('#randomization-group-0').setValue();

      expect(wrapper.vm.formData.questions[0].randomPositionWithinQuestionnaire).toBe(false);
    });

    it('shows the group number only for the group choice', async () => {
      const wrapper = mountedWithQuestion({ type: 'text', randomizationMode: 'position', randomPositionWithinQuestionnaire: true });
      await wrapper.vm.$nextTick();

      expect(wrapper.find('#randomization-group-number-0').exists()).toBe(false);
    });

    it('needs a group number for the group choice', () => {
      expect(methods.hasQuestionError.call(dialogWith([formQuestion({ type: 'text', randomizationMode: 'group', randomizationGroupId: null })]), 0)).toBe(true);
    });
  });

  // A question opened, left as it is and saved again keeps both fields,
  // next to the rest of its config.
  it('keeps the poster and the random position when a choice question is opened and saved', async () => {
    const config = {
      options: ['Yes', 'No'],
      randomPositionWithinQuestionnaire: true,
      posterUrl: 'https://example.test/poster.jpg',
    };

    const saved = await savedAfterLoading({
      type: 'one choice',
      video_url: 'https://example.test/video.mp4',
      is_mandatory: true,
      config,
    });

    expect(saved.config).toEqual(config);
  });
});

// The app leaves a data donation questionnaire out of its schedule lists, so
// it always shows the progress bar and never sends a notification for one.
describe('AddEditQuestionnaireDialog data donation questionnaire settings', () => {
  beforeEach(() => {
    window.axios = { post: jest.fn().mockResolvedValue({}), put: jest.fn().mockResolvedValue({}) };
  });

  const settingIds = ['#show_progress_bar', '#show_notifications', '#notification_text'];

  function mountedDialog(schedule = null, props = {}) {
    return mount(AddEditQuestionnaireDialog, {
      props: { projectId: 1, nextQuestionnaireId: 1, schedule, ...props },
      global: { stubs: { SchedulePreview: true } },
    });
  }

  // A new questionnaire that passes isValid, so save() sends it.
  function newQuestionnaire() {
    const wrapper = mountedDialog();
    wrapper.vm.formData.name = 'Donation';
    wrapper.vm.formData.start_date_time.date = '2026-11-11';
    wrapper.vm.addQuestion();
    Object.assign(wrapper.vm.formData.questions[0], { text: 'Question', type: 'text' });

    return wrapper;
  }

  function openedQuestionnaire(fields) {
    return mountedDialog({
      id: 7,
      name: 'Donation',
      questionnaire_id: 3,
      type: 'single',
      questions: [{ uuid: 'q-1', text: 'Question', type: 'text', is_mandatory: true, config: {} }],
      ...fields,
    });
  }

  function shownSettings(wrapper) {
    return settingIds.filter(id => wrapper.find(id).exists());
  }

  function sentSettings(payload) {
    return { show_progress_bar: payload.show_progress_bar, show_notifications: payload.show_notifications };
  }

  function ticked(wrapper) {
    return {
      progressBar: wrapper.find('#show_progress_bar').element.checked,
      notifications: wrapper.find('#show_notifications').element.checked,
    };
  }

  describe('break between data donations', () => {
    it('is sent with a data donation questionnaire', async () => {
      const wrapper = newQuestionnaire();
      await wrapper.find('#data_donation_android').setValue();
      await wrapper.find('#data-donation-break').setValue('1.5');

      await wrapper.vm.save();

      expect(window.axios.post.mock.calls[0][1].data_donation_break).toBe(1.5);
    });

    it('is sent as null when emptied', async () => {
      const wrapper = mountedDialog(null, { dataDonationBreak: 6 });
      Object.assign(wrapper.vm.formData, { name: 'Donation' });
      wrapper.vm.formData.start_date_time.date = '2026-11-11';
      wrapper.vm.addQuestion();
      Object.assign(wrapper.vm.formData.questions[0], { text: 'Question', type: 'text' });
      await wrapper.find('#data_donation_ios').setValue();
      await wrapper.find('#data-donation-break').setValue('');

      await wrapper.vm.save();

      expect(window.axios.post.mock.calls[0][1].data_donation_break).toBeNull();
    });

    it('is not sent with a regular questionnaire', async () => {
      const wrapper = newQuestionnaire();

      await wrapper.vm.save();

      expect(window.axios.post.mock.calls[0][1]).not.toHaveProperty('data_donation_break');
    });
  });

  // The date fields are hidden for a data donation questionnaire, and the
  // server never sends its start date to the app.
  describe('without a start date', () => {
    function undatedQuestionnaire() {
      const wrapper = mountedDialog();
      wrapper.vm.formData.name = 'Donation';
      wrapper.vm.addQuestion();
      Object.assign(wrapper.vm.formData.questions[0], { text: 'Question', type: 'text' });

      return wrapper;
    }

    it('can save a new data donation questionnaire whose type was picked before any date', async () => {
      const wrapper = undatedQuestionnaire();
      await wrapper.find('#data_donation_ios').setValue();

      await wrapper.vm.save();

      expect(window.axios.post).toHaveBeenCalledTimes(1);
    });

    it('still needs a start date for a new questionnaire that is not a data donation one', async () => {
      const wrapper = undatedQuestionnaire();
      await wrapper.vm.$nextTick();

      expect(wrapper.vm.isValid).toBe(false);
    });
  });

  describe('in the form', () => {
    it('shows the progress bar and notification settings for a questionnaire that is not a data donation one', async () => {
      const wrapper = mountedDialog();
      await wrapper.vm.$nextTick();

      expect(shownSettings(wrapper)).toEqual(settingIds);
    });

    it('hides the progress bar and notification settings for an iOS data donation questionnaire', async () => {
      const wrapper = mountedDialog();
      await wrapper.find('#data_donation_ios').setValue();

      expect(shownSettings(wrapper)).toEqual([]);
    });

    it('hides the progress bar and notification settings for an Android data donation questionnaire', async () => {
      const wrapper = mountedDialog();
      await wrapper.find('#data_donation_android').setValue();

      expect(shownSettings(wrapper)).toEqual([]);
    });

    it('hides them on an opened data donation questionnaire', async () => {
      const wrapper = openedQuestionnaire({ is_android_data_donation: true });
      await wrapper.vm.$nextTick();

      expect(shownSettings(wrapper)).toEqual([]);
    });

    it('says what the app does instead for a data donation questionnaire', async () => {
      const wrapper = mountedDialog();
      await wrapper.find('#data_donation_ios').setValue();

      expect(wrapper.find('#donation-progress-notifications-note').exists()).toBe(true);
    });

    it('shows no such note for a questionnaire that is not a data donation one', async () => {
      const wrapper = mountedDialog();
      await wrapper.vm.$nextTick();

      expect(wrapper.find('#donation-progress-notifications-note').exists()).toBe(false);
    });

    it('says the scheduling options do not apply to a data donation questionnaire', async () => {
      const wrapper = mountedDialog();
      await wrapper.find('#data_donation_android').setValue();

      expect(wrapper.find('#data-donation-note').text()).toContain('options above don\'t apply and are hidden');
    });

    it('explains when data donations show in a highlighted box', () => {
      const wrapper = mountedDialog();

      expect(wrapper.find('#data-donation-help').text()).toContain('they only show directly after another questionnaire');
    });
  });

  describe('on save', () => {
    it('sends the progress bar on and notifications off for a new iOS data donation questionnaire', async () => {
      const wrapper = newQuestionnaire();
      await wrapper.find('#show_progress_bar').setValue(false);
      await wrapper.find('#data_donation_ios').setValue();

      await wrapper.vm.save();

      expect(sentSettings(window.axios.post.mock.calls[0][1])).toEqual({ show_progress_bar: true, show_notifications: false });
    });

    it('sends the progress bar on and notifications off for a new Android data donation questionnaire', async () => {
      const wrapper = newQuestionnaire();
      await wrapper.find('#show_progress_bar').setValue(false);
      await wrapper.find('#data_donation_android').setValue();

      await wrapper.vm.save();

      expect(sentSettings(window.axios.post.mock.calls[0][1])).toEqual({ show_progress_bar: true, show_notifications: false });
    });

    it('sends the progress bar on and notifications off for an opened data donation questionnaire saved with other values', async () => {
      const wrapper = openedQuestionnaire({
        is_ios_data_donation: true,
        notification_config: { show_progress_bar: false, show_notifications: true, notification_text: 'Hello' },
      });
      await wrapper.vm.$nextTick();

      await wrapper.vm.save();

      expect(sentSettings(window.axios.put.mock.calls[0][1])).toEqual({ show_progress_bar: true, show_notifications: false });
    });

    it('sends the progress bar on and notifications off when an opened questionnaire becomes a data donation one', async () => {
      const wrapper = openedQuestionnaire({
        notification_config: { show_progress_bar: false, show_notifications: true, notification_text: 'Hello' },
      });
      await wrapper.find('#data_donation_android').setValue();

      await wrapper.vm.save();

      expect(sentSettings(window.axios.put.mock.calls[0][1])).toEqual({ show_progress_bar: true, show_notifications: false });
    });

    it('sends the form values for a questionnaire that is not a data donation one', async () => {
      const wrapper = newQuestionnaire();
      await wrapper.find('#show_progress_bar').setValue(false);

      await wrapper.vm.save();

      expect(sentSettings(window.axios.post.mock.calls[0][1])).toEqual({ show_progress_bar: false, show_notifications: true });
    });
  });

  // The hidden values are left as they were, so switching back shows them.
  describe('when switched back to not a data donation questionnaire', () => {
    it('shows the values the new questionnaire had before', async () => {
      const wrapper = mountedDialog();
      await wrapper.find('#show_progress_bar').setValue(false);
      await wrapper.find('#data_donation_ios').setValue();

      await wrapper.find('#data_donation_none').setValue();

      expect(ticked(wrapper)).toEqual({ progressBar: false, notifications: true });
    });

    // Saved before the editor hid the settings, so they can hold anything.
    it('shows the saved values of an opened data donation questionnaire', async () => {
      const wrapper = openedQuestionnaire({
        is_ios_data_donation: true,
        notification_config: { show_progress_bar: false, show_notifications: true },
      });
      await wrapper.vm.$nextTick();

      await wrapper.find('#data_donation_none').setValue();

      expect(ticked(wrapper)).toEqual({ progressBar: false, notifications: true });
    });

    it('sends the values it shows', async () => {
      const wrapper = newQuestionnaire();
      await wrapper.find('#show_progress_bar').setValue(false);
      await wrapper.find('#data_donation_ios').setValue();
      await wrapper.find('#data_donation_none').setValue();

      await wrapper.vm.save();

      expect(sentSettings(window.axios.post.mock.calls[0][1])).toEqual({ show_progress_bar: false, show_notifications: true });
    });
  });
});

// The app numbers items by position, and the server maps each answer back to
// a question by its place. Questions move with up and down buttons; once a
// questionnaire has answers, saved questions stay where they are.
describe('AddEditQuestionnaireDialog question order', () => {
  beforeEach(() => {
    window.axios = { post: jest.fn().mockResolvedValue({}), put: jest.fn().mockResolvedValue({}) };
  });

  function backendQuestion(uuid, fields = {}) {
    return { uuid, text: `Question ${uuid}`, type: 'text', is_mandatory: true, config: {}, ...fields };
  }

  function openedQuestionnaire(questions, fields = {}) {
    return mount(AddEditQuestionnaireDialog, {
      props: {
        projectId: 1,
        nextQuestionnaireId: 1,
        schedule: { id: 7, name: 'Daily', questionnaire_id: 3, type: 'single', questions, ...fields },
      },
      global: { stubs: { SchedulePreview: true } },
    });
  }

  function withSaved(uuids, fields = {}) {
    return openedQuestionnaire(uuids.map(uuid => backendQuestion(uuid)), fields);
  }

  async function addNewQuestion(wrapper, text) {
    wrapper.vm.addQuestion();
    Object.assign(wrapper.vm.formData.questions.at(-1), { text, type: 'text' });
    await wrapper.vm.$nextTick();
  }

  // Saved questions by uuid, new ones by text.
  function order(wrapper) {
    return wrapper.vm.formData.questions.map(q => q.uuid || q.text);
  }

  function isDisabled(wrapper, selector) {
    return wrapper.find(selector).attributes('disabled') !== undefined;
  }

  function textareaShowing(wrapper, text) {
    return wrapper.findAll('textarea').find(textarea => textarea.element.value === text).element;
  }

  describe('moving', () => {
    it('moves a question down, keeping its uuid and fields', async () => {
      const wrapper = openedQuestionnaire([
        backendQuestion('q-a', { config: { placeholder: 'Type here' } }),
        backendQuestion('q-b'),
      ]);
      await wrapper.vm.$nextTick();

      await wrapper.find('#move-down-0').trigger('click');

      expect(wrapper.vm.formData.questions[1]).toMatchObject({ uuid: 'q-a', text: 'Question q-a', placeholder: 'Type here' });
    });

    it('moves a question up', async () => {
      const wrapper = withSaved(['q-a', 'q-b']);
      await wrapper.vm.$nextTick();

      await wrapper.find('#move-up-1').trigger('click');

      expect(order(wrapper)).toEqual(['q-b', 'q-a']);
    });

    it('saves the questions in their new order', async () => {
      const wrapper = withSaved(['q-a', 'q-b']);
      await wrapper.vm.$nextTick();
      await wrapper.find('#move-down-0').trigger('click');

      await wrapper.vm.save();

      expect(window.axios.put.mock.calls[0][1].questions.map(q => q.uuid)).toEqual(['q-b', 'q-a']);
    });

    it('cannot move the first question up', async () => {
      const wrapper = withSaved(['q-a', 'q-b']);
      await wrapper.vm.$nextTick();

      expect(isDisabled(wrapper, '#move-up-0')).toBe(true);
    });

    it('cannot move the last question down', async () => {
      const wrapper = withSaved(['q-a', 'q-b']);
      await wrapper.vm.$nextTick();

      expect(isDisabled(wrapper, '#move-down-1')).toBe(true);
    });

    it('leaves the order alone when asked to move the first question up', () => {
      const wrapper = withSaved(['q-a', 'q-b']);

      wrapper.vm.moveQuestion(0, -1);

      expect(order(wrapper)).toEqual(['q-a', 'q-b']);
    });

    it('sends a new question without its client-side key', async () => {
      const wrapper = withSaved(['q-a']);
      await addNewQuestion(wrapper, 'New question');

      await wrapper.vm.save();

      expect(Object.keys(window.axios.put.mock.calls[0][1].questions[1]))
        .toEqual(['text', 'image_url', 'video_url', 'type', 'mandatory', 'config', 'item_id']);
    });
  });

  // With the list keyed by index, Vue would patch each card in place and the
  // moved question's text would show up in another card's textarea.
  describe('list key', () => {
    it('keeps a saved question in its own card when it moves', async () => {
      const wrapper = withSaved(['q-a', 'q-b']);
      await wrapper.vm.$nextTick();
      const textarea = textareaShowing(wrapper, 'Question q-a');

      await wrapper.find('#move-down-0').trigger('click');

      expect(textareaShowing(wrapper, 'Question q-a')).toBe(textarea);
    });

    it('keeps a new question in its own card when it moves', async () => {
      const wrapper = withSaved(['q-a']);
      await addNewQuestion(wrapper, 'New one');
      await addNewQuestion(wrapper, 'New two');
      const textarea = textareaShowing(wrapper, 'New two');

      await wrapper.find('#move-up-2').trigger('click');

      expect(textareaShowing(wrapper, 'New two')).toBe(textarea);
    });
  });

  // The app files answers under the item ID, so moving stays free, but
  // a saved item's ID locks once the questionnaire has answers.
  describe('when the questionnaire has answers', () => {
    it('can move a saved question down', async () => {
      const wrapper = withSaved(['q-a', 'q-b'], { has_entries: true });
      await wrapper.vm.$nextTick();

      expect(isDisabled(wrapper, '#move-down-0')).toBe(false);
    });

    it('moves a saved question', async () => {
      const wrapper = withSaved(['q-a', 'q-b'], { has_entries: true });
      await wrapper.vm.$nextTick();

      await wrapper.find('#move-down-0').trigger('click');

      expect(order(wrapper)).toEqual(['q-b', 'q-a']);
    });

    it('locks the ID of a saved item', async () => {
      const wrapper = withSaved(['q-a', 'q-b'], { has_entries: true });
      await wrapper.vm.$nextTick();

      expect(isDisabled(wrapper, '#item-id-input-0')).toBe(true);
    });

    it('leaves the ID of a new item editable', async () => {
      const wrapper = withSaved(['q-a'], { has_entries: true });
      await addNewQuestion(wrapper, 'New one');

      expect(isDisabled(wrapper, '#item-id-input-1')).toBe(false);
    });

    it('cannot reassign the IDs', async () => {
      const wrapper = withSaved(['q-a', 'q-b'], { has_entries: true });
      await wrapper.vm.$nextTick();

      expect(isDisabled(wrapper, '#reassign-item-ids')).toBe(true);
    });

    it('gives a new item an ID above a deleted one', () => {
      const wrapper = withSaved(['q-a', 'q-b'], { has_entries: true });

      wrapper.vm.removeQuestion(1);
      wrapper.vm.addQuestion();

      expect(wrapper.vm.formData.questions.at(-1).itemId).toBe(3);
    });

    it('blocks a new item with a deleted item\'s ID', async () => {
      const wrapper = withSaved(['q-a', 'q-b'], { has_entries: true });
      wrapper.vm.removeQuestion(1);
      await addNewQuestion(wrapper, 'New one');

      wrapper.vm.formData.questions[1].itemId = 2;

      expect(wrapper.vm.validationErrors)
        .toContain('Item 2: This questionnaire already has answers, so a new item needs an ID above 2: a lower one may belong to a deleted item that has answers.');
    });

    it('says why the IDs are locked', async () => {
      const wrapper = withSaved(['q-a', 'q-b'], { has_entries: true });
      await wrapper.vm.$nextTick();

      expect(wrapper.find('#item-ids-locked-note').exists()).toBe(true);
    });
  });

  describe('when the questionnaire has no answers', () => {
    it('leaves the ID of a saved item editable', async () => {
      const wrapper = withSaved(['q-a', 'q-b'], { has_entries: false });
      await wrapper.vm.$nextTick();

      expect(isDisabled(wrapper, '#item-id-input-0')).toBe(false);
    });

    it('can reassign the IDs', async () => {
      const wrapper = withSaved(['q-a', 'q-b'], { has_entries: false });
      await wrapper.vm.$nextTick();

      expect(isDisabled(wrapper, '#reassign-item-ids')).toBe(false);
    });

    it('shows no lock note', async () => {
      const wrapper = withSaved(['q-a', 'q-b'], { has_entries: false });
      await wrapper.vm.$nextTick();

      expect(wrapper.find('#item-ids-locked-note').exists()).toBe(false);
    });
  });

  // The app counts a jump's items and a randomization group's members by
  // position, so a move can change what they cover. The editor warns, and
  // still saves.
  describe('jump and randomization group warning', () => {
    const jumpOverOne = { type: 'one choice', config: { options: ['Yes', 'No'], jump: { jumpCondition: '0', jumpOver: 1 } } };
    const inGroupOne = { config: { randomizationGroupId: 1 } };

    async function moved(questions, ...buttons) {
      const wrapper = openedQuestionnaire(questions);
      await wrapper.vm.$nextTick();
      for (const button of buttons) {
        await wrapper.find(button).trigger('click');
      }

      return wrapper;
    }

    function warned(wrapper, which) {
      return wrapper.find(`#question-order-${which}-warning`).exists();
    }

    it('warns when a move changes which question a jump skips', async () => {
      const wrapper = await moved(
        [backendQuestion('q-a', jumpOverOne), backendQuestion('q-b'), backendQuestion('q-c')],
        '#move-up-2',
      );

      expect(warned(wrapper, 'jump')).toBe(true);
    });

    it('warns when the question with the jump moves', async () => {
      const wrapper = await moved(
        [backendQuestion('q-a', jumpOverOne), backendQuestion('q-b'), backendQuestion('q-c')],
        '#move-down-0',
      );

      expect(warned(wrapper, 'jump')).toBe(true);
    });

    it('does not warn about a jump when the skipped question stays the same', async () => {
      const wrapper = await moved(
        [backendQuestion('q-a', jumpOverOne), backendQuestion('q-b'), backendQuestion('q-c'), backendQuestion('q-d')],
        '#move-up-3',
      );

      expect(warned(wrapper, 'jump')).toBe(false);
    });

    it('does not warn about a jump when the skipped questions only swap places', async () => {
      const jumpOverTwo = { ...jumpOverOne, config: { ...jumpOverOne.config, jump: { jumpCondition: '0', jumpOver: 2 } } };
      const wrapper = await moved(
        [backendQuestion('q-a', jumpOverTwo), backendQuestion('q-b'), backendQuestion('q-c'), backendQuestion('q-d')],
        '#move-up-2',
      );

      expect(warned(wrapper, 'jump')).toBe(false);
    });

    it('does not warn about a jump once a question is moved there and back', async () => {
      const wrapper = await moved(
        [backendQuestion('q-a', jumpOverOne), backendQuestion('q-b'), backendQuestion('q-c')],
        '#move-up-2',
        '#move-down-1',
      );

      expect(warned(wrapper, 'jump')).toBe(false);
    });

    it('warns when a move splits a randomization group', async () => {
      const wrapper = await moved(
        [backendQuestion('q-a', inGroupOne), backendQuestion('q-b', inGroupOne), backendQuestion('q-c')],
        '#move-up-2',
      );

      expect(warned(wrapper, 'group')).toBe(true);
    });

    it('does not warn about a group that stays together', async () => {
      const wrapper = await moved(
        [backendQuestion('q-a', inGroupOne), backendQuestion('q-b', inGroupOne), backendQuestion('q-c'), backendQuestion('q-d')],
        '#move-up-3',
      );

      expect(warned(wrapper, 'group')).toBe(false);
    });

    it('does not warn about a group that was already split when the questionnaire was opened', async () => {
      const wrapper = await moved(
        [backendQuestion('q-a', inGroupOne), backendQuestion('q-b'), backendQuestion('q-c', inGroupOne), backendQuestion('q-d')],
        '#move-up-3',
      );

      expect(warned(wrapper, 'group')).toBe(false);
    });

    it('shows no warning before any move', async () => {
      const jumpInGroupOne = { ...jumpOverOne, config: { ...jumpOverOne.config, randomizationGroupId: 1 } };
      const wrapper = await moved(
        [backendQuestion('q-a', jumpInGroupOne), backendQuestion('q-b'), backendQuestion('q-c', inGroupOne)],
      );

      expect([warned(wrapper, 'jump'), warned(wrapper, 'group')]).toEqual([false, false]);
    });
  });
});

// Each item keeps a stored ID, which the app gets as itemId and files the
// answers under. Text-only items have one too, but the app gets none.
describe('AddEditQuestionnaireDialog item IDs', () => {
  beforeEach(() => {
    window.axios = { post: jest.fn().mockResolvedValue({}), put: jest.fn().mockResolvedValue({}) };
  });

  function openedQuestionnaire() {
    return mount(AddEditQuestionnaireDialog, {
      props: {
        projectId: 1,
        nextQuestionnaireId: 1,
        schedule: {
          id: 7,
          name: 'Daily',
          questionnaire_id: 3,
          type: 'single',
          questions: [
            { uuid: 'q-1', item_id: 4, text: 'Welcome', type: 'display', is_mandatory: false, config: {} },
            { uuid: 'q-2', item_id: 9, text: 'Age', type: 'text', is_mandatory: true, config: {} },
            { uuid: 'q-3', item_id: 2, text: 'Mood', type: 'text', is_mandatory: true, config: {} },
          ],
        },
      },
      global: { stubs: { SchedulePreview: true } },
    });
  }

  function itemIds(wrapper) {
    return wrapper.vm.formData.questions.map(question => question.itemId);
  }

  it('shows an item its stored ID', async () => {
    const wrapper = openedQuestionnaire();
    await wrapper.vm.$nextTick();

    expect(wrapper.find('#item-id-input-1').element.value).toBe('9');
  });

  it('gives a new item the highest ID plus one', () => {
    const wrapper = openedQuestionnaire();

    wrapper.vm.addQuestion();

    expect(wrapper.vm.formData.questions.at(-1).itemId).toBe(10);
  });

  it('keeps an item its ID when it moves', () => {
    const wrapper = openedQuestionnaire();

    wrapper.vm.moveQuestion(2, -1);

    expect(itemIds(wrapper)).toEqual([4, 2, 9]);
  });

  it('reassigns the IDs 1 to N in the order of the list', async () => {
    const wrapper = openedQuestionnaire();
    await wrapper.vm.$nextTick();

    await wrapper.find('#reassign-item-ids').trigger('click');

    expect(itemIds(wrapper)).toEqual([1, 2, 3]);
  });

  it('blocks the save when two items have the same ID', () => {
    const wrapper = openedQuestionnaire();

    wrapper.vm.formData.questions[2].itemId = 9;

    expect(wrapper.vm.validationErrors).toContain('Item 3: Two items have the same ID.');
  });

  it('blocks the save for an ID above 999', () => {
    const wrapper = openedQuestionnaire();

    wrapper.vm.formData.questions[1].itemId = 1000;

    expect(wrapper.vm.validationErrors).toContain('Item 2: An item ID must be a whole number from 1 to 999.');
  });

  it('blocks the save for an empty ID', () => {
    const wrapper = openedQuestionnaire();

    wrapper.vm.formData.questions[1].itemId = '';

    expect(wrapper.vm.validationErrors).toContain('Item 2: An item ID must be a whole number from 1 to 999.');
  });

  it('sends each item its ID', async () => {
    const wrapper = openedQuestionnaire();

    await wrapper.vm.save();

    expect(window.axios.put.mock.calls[0][1].questions.map(question => question.item_id)).toEqual([4, 9, 2]);
  });

  it('says a text-only item gives the app no ID', async () => {
    const wrapper = openedQuestionnaire();
    await wrapper.vm.$nextTick();

    expect(wrapper.find('#item-id-note-0').exists()).toBe(true);
  });

  it('says nothing like it for an item with answers', async () => {
    const wrapper = openedQuestionnaire();
    await wrapper.vm.$nextTick();

    expect(wrapper.find('#item-id-note-1').exists()).toBe(false);
  });
});

describe('AddEditQuestionnaireDialog questionnaire ID', () => {
  const other = { id: 8, questionnaire_id: 6, name: 'Other', type: 'single' };

  beforeEach(() => {
    window.axios = { post: jest.fn().mockResolvedValue({}), put: jest.fn().mockResolvedValue({}) };
  });

  function opened(props = {}) {
    const schedule = {
      id: 7,
      name: 'Daily',
      questionnaire_id: 3,
      type: 'single',
      questions: [{ uuid: 'q-1', item_id: 1, text: 'Mood', type: 'text', is_mandatory: true, config: {} }],
    };

    return mount(AddEditQuestionnaireDialog, {
      props: { projectId: 1, nextQuestionnaireId: 7, schedule, allSchedules: [schedule, other], ...props },
      global: { stubs: { SchedulePreview: true } },
    });
  }

  const idField = (wrapper) => wrapper.find('#questionnaire-id-input');

  it('shows the stored questionnaire ID', async () => {
    const wrapper = opened();
    await wrapper.vm.$nextTick();

    expect(idField(wrapper).element.value).toBe('3');
  });

  it('suggests the next free ID for a new questionnaire', async () => {
    const wrapper = opened({ schedule: null });
    await wrapper.vm.$nextTick();

    expect(idField(wrapper).element.value).toBe('7');
  });

  it('blocks the save for an ID another questionnaire has', async () => {
    const wrapper = opened();
    await idField(wrapper).setValue(6);

    expect(wrapper.vm.validationErrors).toContain('Another questionnaire in this project already has this ID.');
  });

  it('blocks the save for an ID of 0', async () => {
    const wrapper = opened();
    await idField(wrapper).setValue(0);

    expect(wrapper.vm.validationErrors).toContain('A questionnaire ID must be a whole number from 1 to 2147483.');
  });

  it('sends the changed ID', async () => {
    const wrapper = opened();
    await idField(wrapper).setValue(12);
    await wrapper.vm.save();

    expect(window.axios.put.mock.calls[0][1].questionnaire_id).toBe(12);
  });

  it('locks the field once participants have logged in', async () => {
    const wrapper = opened({ questionnaireIdsLocked: true });
    await wrapper.vm.$nextTick();

    expect(idField(wrapper).attributes('disabled')).toBeDefined();
  });

  it('keeps the field open for a new questionnaire after logins', async () => {
    const wrapper = opened({ schedule: null, questionnaireIdsLocked: true });
    await wrapper.vm.$nextTick();

    expect(idField(wrapper).attributes('disabled')).toBeUndefined();
  });
});

describe('AddEditQuestionnaireDialog items added after a save attempt', () => {
  beforeEach(() => {
    window.axios = { post: jest.fn().mockResolvedValue({}), put: jest.fn().mockResolvedValue({}) };
  });

  async function afterAFailedSave() {
    const wrapper = mount(AddEditQuestionnaireDialog, {
      props: {
        projectId: 1,
        nextQuestionnaireId: 3,
        schedule: {
          id: 7,
          name: 'Daily',
          questionnaire_id: 3,
          type: 'single',
          questions: [{ uuid: 'q-1', item_id: 1, text: '', type: 'text', is_mandatory: true, config: {} }],
        },
      },
      global: { stubs: { SchedulePreview: true } },
    });
    await wrapper.vm.save();
    wrapper.vm.addQuestion();
    await wrapper.vm.$nextTick();

    return wrapper;
  }

  const cards = (wrapper) => wrapper.findAll('.border-red-300\\!');

  it('shows a new item without the red error look', async () => {
    const wrapper = await afterAFailedSave();

    expect(cards(wrapper)).toHaveLength(1);
  });

  it('leaves a new item out of the list of what blocks the save', async () => {
    const wrapper = await afterAFailedSave();

    expect(wrapper.find('#validation-errors').text()).not.toContain('Item 2');
  });

  it('still keeps the save blocked by a new item', async () => {
    const wrapper = await afterAFailedSave();
    wrapper.vm.formData.questions[0].text = 'Filled in';

    expect(wrapper.vm.isValid).toBe(false);
  });

  it('shows the new item\'s errors after the next save attempt', async () => {
    const wrapper = await afterAFailedSave();
    await wrapper.vm.save();
    await wrapper.vm.$nextTick();

    expect(cards(wrapper)).toHaveLength(2);
  });
});

describe('AddEditQuestionnaireDialog collapsing items', () => {
  async function opened(questions = [
    { uuid: 'q-1', text: '<b>How</b> are you?', type: 'text', is_mandatory: true, config: {} },
    { uuid: 'q-2', text: 'Age', type: 'text', is_mandatory: true, config: {} },
  ]) {
    const wrapper = mount(AddEditQuestionnaireDialog, {
      props: {
        projectId: 1,
        nextQuestionnaireId: 1,
        schedule: { id: 7, name: 'Daily', questionnaire_id: 3, type: 'single', questions },
      },
      global: { stubs: { SchedulePreview: true } },
    });
    await wrapper.vm.$nextTick();

    return wrapper;
  }

  const body = (wrapper, index) => wrapper.find(`#item-body-${index}`);

  it('shows every item open at first', async () => {
    expect(body(await opened(), 0).isVisible()).toBe(true);
  });

  it('hides an item body when its toggle is clicked', async () => {
    const wrapper = await opened();
    await wrapper.find('#toggle-item-0').trigger('click');

    expect(body(wrapper, 0).isVisible()).toBe(false);
  });

  it('leaves the other items open', async () => {
    const wrapper = await opened();
    await wrapper.find('#toggle-item-0').trigger('click');

    expect(body(wrapper, 1).isVisible()).toBe(true);
  });

  it('shows the item text without HTML on a collapsed item', async () => {
    const wrapper = await opened();
    await wrapper.find('#toggle-item-0').trigger('click');

    expect(wrapper.find('#item-preview-0').text()).toBe('How are you?');
  });

  it('opens a collapsed item again with its toggle', async () => {
    const wrapper = await opened();
    await wrapper.find('#toggle-item-0').trigger('click');
    await wrapper.find('#toggle-item-0').trigger('click');

    expect(body(wrapper, 0).isVisible()).toBe(true);
  });

  it('collapses every item at once', async () => {
    const wrapper = await opened();
    await wrapper.find('#collapse-all-items').trigger('click');

    expect([body(wrapper, 0).isVisible(), body(wrapper, 1).isVisible()]).toEqual([false, false]);
  });

  it('opens every item at once', async () => {
    const wrapper = await opened();
    await wrapper.find('#collapse-all-items').trigger('click');
    await wrapper.find('#expand-all-items').trigger('click');

    expect([body(wrapper, 0).isVisible(), body(wrapper, 1).isVisible()]).toEqual([true, true]);
  });

  it('opens a collapsed item that blocks the save', async () => {
    const wrapper = await opened([
      { uuid: 'q-1', text: '', type: 'text', is_mandatory: true, config: {} },
      { uuid: 'q-2', text: 'Age', type: 'text', is_mandatory: true, config: {} },
    ]);
    await wrapper.find('#collapse-all-items').trigger('click');
    await wrapper.vm.save();
    await wrapper.vm.$nextTick();

    expect([body(wrapper, 0).isVisible(), body(wrapper, 1).isVisible()]).toEqual([true, false]);
  });
});

describe('AddEditQuestionnaireDialog form layout and validation', () => {
  const repeating = { id: 5, questionnaire_id: 2, name: 'Daily', type: 'repeating' };

  beforeEach(() => {
    window.axios = { post: jest.fn().mockResolvedValue({}), put: jest.fn().mockResolvedValue({}) };
  });

  function mounted(props = {}) {
    return mount(AddEditQuestionnaireDialog, {
      props: { projectId: 1, nextQuestionnaireId: 1, ...props },
      global: { stubs: { SchedulePreview: true } },
    });
  }

  function saveButton(wrapper) {
    return wrapper.findAll('button').find(button => button.text() === 'Create Questionnaire');
  }

  describe('start after login', () => {
    it('shows the start date fields while unchecked', () => {
      expect(mounted().find('#start-date-fields').exists()).toBe(true);
    });

    it('hides the start date fields when checked', async () => {
      const wrapper = mounted();
      await wrapper.find('#start_on_first_login').setValue(true);

      expect(wrapper.find('#start-date-fields').exists()).toBe(false);
    });

    it('does not need a start date when checked', async () => {
      const wrapper = mounted();
      await wrapper.find('#start_on_first_login').setValue(true);

      expect(wrapper.vm.validationErrors).not.toContain('Enter a start date, or start after the participant logs in.');
    });
  });

  describe('schedule dates for everyone', () => {
    async function repeatingForm() {
      const wrapper = mounted();
      wrapper.vm.formData.type = 'repeating';
      await wrapper.vm.$nextTick();

      return wrapper;
    }

    it('notes that the start date is the same for everyone', () => {
      expect(mounted().find('[data-test="same-start-note"]').text()).toBe('(Same start date and time for everyone)');
    });

    it('notes that the end date is the same for everyone', async () => {
      expect((await repeatingForm()).find('[data-test="same-end-note"]').text()).toBe('(Same end date and time for everyone)');
    });

    it('notes the shared end date also when the start follows login', async () => {
      const wrapper = await repeatingForm();
      await wrapper.find('#start_on_first_login').setValue(true);

      expect(wrapper.find('[data-test="same-end-note"]').exists()).toBe(true);
    });

    it('hides the end date fields with individual end dates', async () => {
      const wrapper = await repeatingForm();
      await wrapper.find('#use_dynamic_end_date').setValue(true);

      expect(wrapper.find('#end-date-fields').exists()).toBe(false);
    });

    it('does not need an end date with individual end dates', async () => {
      const wrapper = await repeatingForm();
      await wrapper.find('#use_dynamic_end_date').setValue(true);

      expect(wrapper.vm.validationErrors).not.toContain('Enter an end date.');
    });
  });

  describe('show after a repeating questionnaire', () => {
    async function checked() {
      const wrapper = mounted({ allSchedules: [repeating] });
      await wrapper.find('#use_show_after_repeating').setValue(true);

      return wrapper;
    }

    it('comes before the schedule dates', () => {
      const html = mounted({ allSchedules: [repeating] }).html();

      expect(html.indexOf('use_show_after_repeating')).toBeLessThan(html.indexOf('start_on_first_login'));
    });

    it('hides start after login when checked', async () => {
      expect((await checked()).find('#start_on_first_login').exists()).toBe(false);
    });

    it('hides the start date fields when checked', async () => {
      expect((await checked()).find('#start-date-fields').exists()).toBe(false);
    });

    it('needs the repeating questionnaire when checked', async () => {
      const wrapper = await checked();

      expect(wrapper.vm.validationErrors).toContain('Select the repeating questionnaire to show this one after.');
    });
  });

  describe('data donation settings', () => {
    it('are shown for a single questionnaire', () => {
      expect(mounted().find('#data-donation-settings').exists()).toBe(true);
    });

    it('are hidden for a repeating questionnaire', async () => {
      const wrapper = mounted();
      wrapper.vm.setTypeRepeating();
      await wrapper.vm.$nextTick();

      expect(wrapper.find('#data-donation-settings').exists()).toBe(false);
    });

    it('hide the break while the questionnaire is no data donation', () => {
      expect(mounted().find('#data-donation-break').exists()).toBe(false);
    });

    it('show the break for a data donation questionnaire', async () => {
      const wrapper = mounted();
      await wrapper.find('#data_donation_android').setValue();

      expect(wrapper.find('#data-donation-break').exists()).toBe(true);
    });

    it('fill the break with the stored one', async () => {
      const wrapper = mounted({ dataDonationBreak: 6 });
      await wrapper.find('#data_donation_ios').setValue();

      expect(wrapper.find('#data-donation-break').element.value).toBe('6');
    });

    it('refuse a negative break', async () => {
      const wrapper = mounted();
      await wrapper.find('#data_donation_ios').setValue();
      await wrapper.find('#data-donation-break').setValue('-1');

      expect(wrapper.vm.validationErrors).toContain('The break must be a number of hours, 0 or more.');
    });
  });

  describe('whole numbers', () => {
    function repeatingDialog() {
      const wrapper = mounted();
      Object.assign(wrapper.vm.formData, { type: 'repeating', daily_interval_duration: 4 });

      return wrapper;
    }

    it('refuses a decimal maximum of submissions per day', async () => {
      const wrapper = repeatingDialog();
      wrapper.vm.formData.max_daily_submits = 1.5;

      expect(wrapper.vm.validationErrors).toContain('Maximum Submissions per Day: Enter a whole number.');
    });

    it('refuses a decimal number of submission opportunities', async () => {
      const wrapper = repeatingDialog();
      wrapper.vm.formData.max_total_submits = 10.5;

      expect(wrapper.vm.validationErrors).toContain('Questionnaire Opportunities per Participant: Enter a whole number.');
    });

    it('refuses a decimal minimum break', async () => {
      const wrapper = repeatingDialog();
      wrapper.vm.formData.min_break_between = 0.5;

      expect(wrapper.vm.validationErrors).toContain('Minimum Break Between Questionnaires (minutes): Enter a whole number.');
    });

    it('refuses a decimal delay after login', async () => {
      const wrapper = mounted();
      Object.assign(wrapper.vm.formData, { start_on_first_login: true, start_hours_after_login: 1.5 });

      expect(wrapper.vm.validationErrors).toContain('Delay after login (hours): Enter a whole number.');
    });

    it('shows the message under the field', async () => {
      const wrapper = repeatingDialog();
      wrapper.vm.formData.max_total_submits = 10.5;
      await wrapper.vm.$nextTick();

      expect(wrapper.text()).toContain('Enter a whole number.');
    });

    it('lets the count fields step by whole numbers', async () => {
      const wrapper = repeatingDialog();
      await wrapper.vm.$nextTick();

      const steps = wrapper.findAll('input[type="number"]').map(input => input.attributes('step'));

      expect(steps.every(step => step === '1')).toBe(true);
    });
  });

  describe('save button', () => {
    it('stays clickable while the form is invalid', () => {
      expect(saveButton(mounted()).attributes('disabled')).toBeUndefined();
    });

    it('lists what is missing after a click on an invalid form', async () => {
      const wrapper = mounted();
      await saveButton(wrapper).trigger('click');

      expect(wrapper.find('#validation-errors').text()).toContain('Enter a questionnaire name.');
    });

    it('does not save an invalid form', async () => {
      const wrapper = mounted();
      await saveButton(wrapper).trigger('click');

      expect(window.axios.post).not.toHaveBeenCalled();
    });

    it('lists nothing before a save attempt', () => {
      expect(mounted().find('#validation-errors').exists()).toBe(false);
    });
  });

  describe('a multiple choice item with one answering option', () => {
    async function withOneOption() {
      const wrapper = mounted();
      wrapper.vm.addQuestion();
      Object.assign(wrapper.vm.formData.questions[0], { text: 'Pick', type: 'checkbox', answers: ['Only'] });
      await wrapper.vm.$nextTick();

      return wrapper;
    }

    it('is not red before a save attempt', async () => {
      const wrapper = await withOneOption();

      expect(wrapper.find('[class~="border-red-300!"]').exists()).toBe(false);
    });

    it('is red after a save attempt', async () => {
      const wrapper = await withOneOption();
      await saveButton(wrapper).trigger('click');

      expect(wrapper.find('[class~="border-red-300!"]').exists()).toBe(true);
    });

    it('is listed after a save attempt', async () => {
      const wrapper = await withOneOption();
      await saveButton(wrapper).trigger('click');

      expect(wrapper.find('#validation-errors').text()).toContain('Item 1: Add at least 2 answering options.');
    });
  });

  describe('whole numbers in items', () => {
    function issuesFor(fields) {
      return AddEditQuestionnaireDialog.computed.validationErrors.call(dialogWith([formQuestion(fields)]))
        .filter(message => message.startsWith('Item 1'));
    }

    it('refuses a decimal number item minimum', () => {
      expect(issuesFor({ type: 'number', config: { minValue: 0.5, maxValue: 10 } })).toContain('Item 1: Min Value: Enter a whole number.');
    });

    it('refuses a decimal number item maximum', () => {
      expect(issuesFor({ type: 'number', config: { minValue: 0, maxValue: 9.5 } })).toContain('Item 1: Max Value: Enter a whole number.');
    });

    it('refuses a decimal number of digits', () => {
      expect(issuesFor({ type: 'number', config: { minValue: 0, maxValue: 10, maxDigits: 2.5 } })).toContain('Item 1: Max Digits (Optional): Enter a whole number.');
    });

    it('refuses a decimal slider minimum', () => {
      expect(issuesFor({ type: 'range', config: { minValue: 0.5, maxValue: 10, steps: 1 } })).toContain('Item 1: Min Value: Enter a whole number.');
    });

    it('takes a decimal slider step size', () => {
      expect(issuesFor({ type: 'range', config: { minValue: 0, maxValue: 10, steps: 0.5 } })).toEqual([]);
    });

    it('takes a decimal number item default', () => {
      expect(issuesFor({ type: 'number', defaultValue: 1.5, config: { minValue: 0, maxValue: 10 } })).toEqual([]);
    });

    it('refuses decimal timer seconds', () => {
      expect(issuesFor({ type: 'text', useTimer: true, timerSeconds: 1.5 })).toContain('Item 1: Time limit (seconds): Enter a whole number.');
    });

    it('skips the timer seconds of an item without a timer', () => {
      expect(issuesFor({ type: 'text', useTimer: false, timerSeconds: 1.5 })).toEqual([]);
    });

    it('refuses a decimal photo quality', () => {
      expect(issuesFor({ type: 'photoUpload', config: { photoUploadOptions: { quality: 50.5 } } })).toContain('Item 1: Quality (optional): Enter a whole number.');
    });

    it('refuses a decimal audio length', () => {
      expect(issuesFor({ type: 'audioUpload', config: { audioUploadOptions: { maxAudioLength: 30.5 } } })).toContain('Item 1: Max audio length (seconds, optional): Enter a whole number.');
    });

    it('takes a decimal audio file size', () => {
      expect(issuesFor({ type: 'audioUpload', config: { audioUploadOptions: { maxFileSize: 2.5 } } })).toEqual([]);
    });

    it('refuses a decimal video length', () => {
      expect(issuesFor({ type: 'videoUpload', config: { videoUploadOptions: { maxVideoLength: 30.5 } } })).toContain('Item 1: Max video length (seconds, optional): Enter a whole number.');
    });

    it('takes a saved whole number that comes back as a string', () => {
      expect(issuesFor({ type: 'text', useTimer: true, timerSeconds: '30' })).toEqual([]);
    });

    it('gives the slider limits whole steps', async () => {
      const wrapper = mounted();
      wrapper.vm.addQuestion();
      Object.assign(wrapper.vm.formData.questions[0], { text: 'Slide', type: 'range' });
      await wrapper.vm.$nextTick();

      const minInput = wrapper.find('input[type="number"][class~="mt-1"]');

      expect(minInput.attributes('step')).toBe('1');
    });
  });

  describe('red borders', () => {
    function redInputs(wrapper) {
      return wrapper.findAll('[class~="border-red-500!"]');
    }

    it('shows no red border before a save attempt', () => {
      expect(redInputs(mounted()).length).toBe(0);
    });

    it('turns the name field red after a failed save', async () => {
      const wrapper = mounted();
      await saveButton(wrapper).trigger('click');

      expect(wrapper.find('input[type="text"]').classes()).toContain('border-red-500!');
    });

    it('clears the red border once the name is filled in', async () => {
      const wrapper = mounted();
      await saveButton(wrapper).trigger('click');
      await wrapper.find('input[type="text"]').setValue('Daily');

      expect(wrapper.find('input[type="text"]').classes()).not.toContain('border-red-500!');
    });

    it('turns the name red again when it is emptied', async () => {
      const wrapper = mounted();
      await saveButton(wrapper).trigger('click');
      await wrapper.find('input[type="text"]').setValue('Daily');
      await wrapper.find('input[type="text"]').setValue('');

      expect(wrapper.find('input[type="text"]').classes()).toContain('border-red-500!');
    });

    async function failedTimerSave() {
      const wrapper = mounted();
      wrapper.vm.addQuestion();
      Object.assign(wrapper.vm.formData.questions[0], { text: 'Timed', type: 'text', useTimer: true, timerSeconds: 1.5 });
      await wrapper.vm.$nextTick();
      await saveButton(wrapper).trigger('click');

      return wrapper;
    }

    function timerInput(wrapper) {
      return wrapper.findAll('input[type="number"]').find(input => input.attributes('placeholder') === 'e.g., 30');
    }

    it('turns a decimal timer red after a failed save', async () => {
      const wrapper = await failedTimerSave();

      expect(timerInput(wrapper).classes()).toContain('border-red-500!');
    });

    it('lists the decimal timer under the form', async () => {
      const wrapper = await failedTimerSave();

      expect(wrapper.find('#validation-errors').text()).toContain('Item 1: Time limit (seconds): Enter a whole number.');
    });

    it('clears the timer border once it is a whole number', async () => {
      const wrapper = await failedTimerSave();
      await timerInput(wrapper).setValue('30');

      expect(timerInput(wrapper).classes()).not.toContain('border-red-500!');
    });
  });
});
