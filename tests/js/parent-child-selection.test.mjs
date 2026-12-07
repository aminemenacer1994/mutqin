import assert from 'node:assert/strict'
import test from 'node:test'
import {
  childById,
  parentChildStorageKey,
  parentShowsChildSelector,
  readStoredParentChildId,
  writeStoredParentChildId,
} from '../../resources/js/scripts/parent/childSelection.js'
import { parentChildSelectorAllowsAll } from '../../resources/js/scripts/parent/navigation.js'

const children = [
  { id: 3, name: 'Adam', avatar_url: '', avatar_initials: 'A' },
  { id: 7, name: 'Sara', avatar_url: '/a.png', avatar_initials: 'S' },
]

test('parentShowsChildSelector covers home, homework, reports, and messages', () => {
  assert.equal(parentShowsChildSelector('overview'), true)
  assert.equal(parentShowsChildSelector('learning'), true)
  assert.equal(parentShowsChildSelector('reports'), true)
  assert.equal(parentShowsChildSelector('messages'), true)
  assert.equal(parentShowsChildSelector('progress'), false)
  assert.equal(parentShowsChildSelector('settings'), false)
})

test('home, homework, and messages can show every child', () => {
  assert.equal(parentChildSelectorAllowsAll('overview'), true)
  assert.equal(parentChildSelectorAllowsAll('learning'), true)
  assert.equal(parentChildSelectorAllowsAll('messages'), true)
  assert.equal(parentChildSelectorAllowsAll('progress'), false)
})

test('child selection storage is scoped per parent user', () => {
  globalThis.window = globalThis
  const store = new Map()
  globalThis.localStorage = {
    getItem: (key) => store.get(key) ?? null,
    setItem: (key, value) => store.set(key, value),
    removeItem: (key) => store.delete(key),
  }
  globalThis.sessionStorage = {
    getItem: () => null,
    setItem: () => {},
    removeItem: () => {},
  }

  assert.equal(parentChildStorageKey(42), 'mutqin_parent_active_child:42')
  writeStoredParentChildId(42, 3)
  assert.equal(readStoredParentChildId(42), 3)
  writeStoredParentChildId(42, null)
  assert.equal(readStoredParentChildId(42), 0)
})

test('childById resolves linked children only', () => {
  assert.equal(childById(children, 3)?.name, 'Adam')
  assert.equal(childById(children, 99), null)
})