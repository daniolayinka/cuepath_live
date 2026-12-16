import { test } from 'node:test';
import assert from 'node:assert/strict';
import { ref } from 'vue';
import { usePreviewBackground } from '../../../resources/js/lib/preview-background.js';
function setup() {
    const mediaActive = ref(true);
    const selection = ref({ id: 'document', kind: 'docx', page: 3 });
    const fallback = ref({ id: 'old-live-document', kind: 'docx' });
    return { mediaActive, selection, fallback, ...usePreviewBackground({ mediaActive, selection, fallback }) };
}
test('document BG clears in Files and stays cleared across media and text sections', () => {
    const s = setup();
    assert.equal(s.available.value, true);
    s.toggle();
    assert.equal(s.enabled.value, true);
    s.toggle();
    assert.equal(s.source.value, null);
    assert.equal(s.override.value, null);
    s.selection.value = { id: 'slideshow', kind: 'slideshow' };
    assert.equal(s.source.value.id, 'slideshow');
    s.mediaActive.value = false;
    assert.equal(s.source.value, null);
    assert.equal(s.override.value, null);
    s.fallback.value = { id: 'old-live-document', revision: 99 };
    assert.equal(s.source.value, null);
});
test('new media replaces the pinned file; text BG off/on restores that new media', () => {
    const s = setup();
    s.toggle();
    s.selection.value = { id: 'slideshow', kind: 'slideshow' };
    assert.equal(s.enabled.value, false);
    s.toggle();
    s.mediaActive.value = false;
    assert.equal(s.source.value.id, 'slideshow');
    s.toggle();
    assert.equal(s.source.value, null);
    s.toggle();
    assert.equal(s.source.value.id, 'slideshow');
});
test('file page selection can explicitly replace a pinned page and video is supported', () => {
    const s = setup();
    s.toggle();
    s.selection.value = { id: 'document', kind: 'docx', page: 4 };
    assert.equal(s.enabled.value, false);
    s.toggle();
    s.mediaActive.value = false;
    assert.equal(s.source.value.page, 4);
    s.mediaActive.value = true;
    s.selection.value = { id: 'video', kind: 'video', position: 20 };
    s.toggle();
    s.mediaActive.value = false;
    assert.equal(s.source.value.id, 'video');
});

test('text BG restores the last background after a hidden composition is sent Live', () => {
    const s = setup();
    s.mediaActive.value = false;
    assert.equal(s.source.value.id, 'old-live-document');
    s.toggle();
    s.fallback.value = null;
    assert.equal(s.source.value, null);
    assert.equal(s.available.value, true);
    s.toggle();
    assert.equal(s.source.value.id, 'old-live-document');
});
