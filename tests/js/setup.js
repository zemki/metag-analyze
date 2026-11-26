// Import any global test utilities
import '@testing-library/jest-dom';
import { config } from '@vue/test-utils';
import { trans } from '@/utils/trans';
import { emitter, viteEnv } from './mocks/app';
import { TextEncoder, TextDecoder } from 'util';

// jsdom does not provide TextEncoder/TextDecoder; altcha (imported via app.js) needs them
if (typeof global.TextEncoder === 'undefined') {
  global.TextEncoder = TextEncoder;
}
if (typeof global.TextDecoder === 'undefined') {
  global.TextDecoder = TextDecoder;
}

// Mock import.meta.env
global.import = {
  meta: {
    env: {
      VITE_ENV_MODE: 'development',
    }
  }
};

// Make emitter available globally
global.emitter = emitter;

// Mock global objects that might be used in components
global.window = Object.create(window);
global.window.matchMedia = jest.fn().mockImplementation(query => ({
  matches: false,
  media: query,
  onchange: null,
  addListener: jest.fn(),
  removeListener: jest.fn(),
  addEventListener: jest.fn(),
  removeEventListener: jest.fn(),
  dispatchEvent: jest.fn(),
}));

// Mock window.trans
global.window.trans = {};

// Components call the global trans(key); in tests it returns the English key
config.global.mocks = { ...config.global.mocks, trans };

// Mock localStorage
const localStorageMock = (function() {
  let store = {};
  return {
    getItem: jest.fn(key => store[key] || null),
    setItem: jest.fn((key, value) => {
      store[key] = value.toString();
    }),
    removeItem: jest.fn(key => {
      delete store[key];
    }),
    clear: jest.fn(() => {
      store = {};
    }),
    key: jest.fn(index => Object.keys(store)[index] || null),
    get length() {
      return Object.keys(store).length;
    }
  };
})();
Object.defineProperty(window, 'localStorage', { value: localStorageMock });

// Mock axios globally
global.axios = {
  get: jest.fn(() => Promise.resolve({ data: {} })),
  post: jest.fn(() => Promise.resolve({ data: {} })),
  put: jest.fn(() => Promise.resolve({ data: {} })),
  delete: jest.fn(() => Promise.resolve({ data: {} })),
  patch: jest.fn(() => Promise.resolve({ data: {} })),
  defaults: {
    headers: {
      common: {}
    }
  }
};

// Provide global window.axios too since many components expect it
global.window.axios = global.axios;
