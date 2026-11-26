import { trans } from '@/utils/trans';

describe('trans', () => {
  afterEach(() => {
    window.trans = {};
  });

  it('returns the translation when there is one', () => {
    window.trans = { Save: 'Speichern' };
    expect(trans('Save')).toBe('Speichern');
  });

  it('returns the English key when there is no translation', () => {
    expect(trans('Save')).toBe('Save');
  });

  it('returns the English key when the translation is empty', () => {
    window.trans = { Save: '' };
    expect(trans('Save')).toBe('Save');
  });

  it('returns an empty text for a key that is not a string', () => {
    expect(trans(undefined)).toBe('');
  });

  it('fills placeholders in the translation', () => {
    window.trans = { 'Delete :name?': ':name löschen?' };
    expect(trans('Delete :name?', { name: 'Q1' })).toBe('Q1 löschen?');
  });

  it('fills placeholders in the English key', () => {
    expect(trans('Delete :name?', { name: 'Q1' })).toBe('Delete Q1?');
  });

  it('does not let a short placeholder eat a longer one', () => {
    expect(trans(':count of :counted', { count: 1, counted: 2 })).toBe('1 of 2');
  });
});
