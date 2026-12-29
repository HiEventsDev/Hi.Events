import {expect, test} from '@playwright/test';
import {applyUserGeneratedLinkSafety, USER_GENERATED_LINK_REL} from '../../../frontend/src/utilites/userGeneratedHtml';

const SAFE = `rel="${USER_GENERATED_LINK_REL}" target="_blank"`;

test('a link gets the safe rel and target in place of its own', () => {
  expect(applyUserGeneratedLinkSafety('<a href="https://example.org" rel="author" target=\'_self\'>x</a>'))
    .toBe(`<a href="https://example.org" ${SAFE}>x</a>`);
});

test('text that looks like a rel inside another attribute is left alone', () => {
  const attributes = 'title="x rel=x" href="https://example.org/autofocus/onfocus=alert(1)//"';

  expect(applyUserGeneratedLinkSafety(`<a ${attributes}>x</a>`)).toBe(`<a ${attributes} ${SAFE}>x</a>`);
});

test('text that looks like a target inside a single-quoted attribute is left alone', () => {
  const attributes = `title='x target="x' href='https://example.org/onclick=alert(1)//'`;

  expect(applyUserGeneratedLinkSafety(`<a ${attributes}>x</a>`)).toBe(`<a ${attributes} ${SAFE}>x</a>`);
});

test('a closing bracket inside an attribute does not end the link early', () => {
  const attributes = 'title="a > b" href="https://example.org"';

  expect(applyUserGeneratedLinkSafety(`<a ${attributes}>x</a>`)).toBe(`<a ${attributes} ${SAFE}>x</a>`);
});

test('attributes whose names only contain rel or target are kept', () => {
  expect(applyUserGeneratedLinkSafety('<a data-rel="a" data-target="b">x</a>')).toBe(`<a data-rel="a" data-target="b" ${SAFE}>x</a>`);
});
