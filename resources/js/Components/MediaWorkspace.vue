<script setup>
import OpenInCompanion from "./OpenInCompanion.vue";
import ProductionControls from "./ProductionControls.vue";
import CuePathGlyph from "./CuePathGlyph.vue";
import {
    computed,
    ref,
    watch,
    onMounted,
    onBeforeUnmount,
    nextTick,
} from "vue";
import {
    Save,
    Pencil,
    Send,
    Image,
    FileText,
    Plus,
    Search,
    Upload,
    FolderOpen,
    Play,
    Pause,
    Square,
    SkipBack,
    SkipForward,
    Trash2,
    Link2,
    RefreshCw,
    Volume2,
    VolumeX,
    MoreHorizontal,
} from "lucide-vue-next";
import { api } from "../lib/api";
import { inspectPdf } from "../lib/pdf";
import { mediaPosition, slideshowIndex } from "../lib/media";
import { optimiseImage } from "../lib/image-upload";
import PdfPage from "./PdfPage.vue";
import DocumentPage from "./DocumentPage.vue";
import NativePresentation from "./NativePresentation.vue";
import WordSlidesEditor from "./WordSlidesEditor.vue";
const wordEditor = ref(false);
const fileFlow = ref("");
const fileExtensions = { pdf: ".pdf", word: ".docx", powerpoint: ".pptx" };
const fileChoices = [
    { id: "pdf", title: "PDF to slides", icon: FileText, note: "Present each PDF page as a slide with its original layout." },
    { id: "powerpoint", title: "Upload PowerPoint", icon: Upload, note: "Choose a .pptx file. Preview the slides as static pages, then send a slide to Live." },
    { id: "word", title: "Word into slides", icon: FileText, note: "Turn DOCX text into simple pages with adjustable text size." },
    { id: "visual", title: "Convert Word to visualised slides", icon: Image, note: "Build a designed deck from Word headings, images and private presenter notes. Review it before saving." },
];
function selectFileFlow(id) {
    fileFlow.value = id;
    selectedId.value = "";
    error.value = "";
    uploadFile.value = null;
    uploadAsset.value = null;
    wordEditor.value = id === "visual";
    addingItem.value = true;
}
function startFileGroup(id = "") {
    newGroup("file");
    selectFileFlow(id);
    nextTick(() => workspace.value?.querySelector(".media-group-toolbar input")?.focus());
}
async function resolveWordGroup(documentName) {
    const creating = groupDraft.value;
    if (creating && !groupName.value.trim()) groupName.value = documentName;
    working.value = true;
    try {
        await ensureGroup();
        if (creating) renaming.value = false;
        if (!groupId.value)
            throw Error("Enter a group name above before converting.");
        return groupId.value;
    } finally {
        working.value = false;
    }
}

function wordSaved({ presenter_notes, ...asset }) {
    assets.value = [
        asset,
        ...assets.value.filter((row) => row.id !== asset.id),
    ];
    selectedId.value = asset.id;
    addingItem.value = false;
    wordEditor.value = false;
    pages.value = asset.metadata.pages;
}
function wordCancelled(id) {
    assets.value = assets.value.filter((asset) => asset.id !== id);
    selectedId.value = "";
    wordEditor.value = false;
    emit("preview", null);
}
function closeWord() {
    fileFlow.value = "";
    wordEditor.value = false;
    emit("preview", preview.value);
}
function wordCreated(asset) {
    mutationVersion++;
    assets.value.unshift(asset);
    selectedId.value = asset.id;
    addingItem.value = false;
}
const props = defineProps({
    landing: Object,
    kind: String,
    previewFit: { type: String, default: "contain" },
    active: Boolean,
    live: Object,
    busy: Boolean,
    clockOffset: Number,
    playerProgress: Object,
    memory: { type: Object, default: () => ({}) },
});
const renaming = ref(props.memory.groupName !== props.memory.savedGroupName);
const workspace = ref(null);
const editingItem = ref(false),
    itemTitle = ref(""),
    renameInput = ref(null);
const showImagePicker = ref(false),
    imagePickerQuery = ref(""),
    imagePickerPage = ref(1),
    imagePickerDialog = ref(null),
    imagePickerSearch = ref(null);
const emit = defineEmits(["preview", "ready", "live", "error", "send", "handover"]);
const groups = ref([]),
    groupName = ref(props.memory.groupName || ""),
    groupDraft = ref(
        props.memory.groupDraft ??
            (!props.memory.groupId && !props.memory.selectedId),
    ),
    addingItem = ref(props.memory.addingItem ?? true),
    savedGroupName = ref(props.memory.savedGroupName || ""),
    groupId = ref(props.memory.groupId || ""),
    assets = ref([]),
    cloudReady = ref(false),
    loading = ref(false),
    working = ref(false),
    error = ref(""),
    notice = ref("");
const selectedId = ref(props.memory.selectedId || ""),
    query = ref(props.memory.query || ""),
    link = ref(props.memory.link || ""),
    title = ref(props.memory.title || ""),
    linkKind = ref(
        props.memory.linkKind || (props.kind === "file" ? "pdf" : "video"),
    );
const draftKind = ref(
    props.memory.groupKind || (props.kind === "file" ? "file" : "video"),
);
const showGroupTypes = ref(false);
const createMenuButton = ref(null);
function closeCreateMenu() {
    showGroupTypes.value = false;
    createMenuButton.value?.focus();
}
const fileInput = ref(null),
    progress = ref(0),
    uploading = ref(false),
    uploadFile = ref(null),
    uploadAsset = ref(null),
    maxUpload = ref(524288000);
const keepGraphics = computed(() => props.kind !== "file");
const slideshowBaseline = ref("");
const slideshowDraft = ref(null),
    slideInput = ref(null),
    slideDragging = ref(null),
    preparing = ref(false),
    optimising = ref(false),
    uploadTitle = ref("");
const availableImages = computed(() =>
    assets.value.filter((a) => a.kind === "image" && a.status === "ready"),
);
const pickerPageSize = 12;
const filteredPickerImages = computed(() =>
    availableImages.value.filter((image) =>
        image.title
            .toLowerCase()
            .includes(imagePickerQuery.value.toLowerCase()),
    ),
);
const pickerPageCount = computed(() =>
    Math.max(1, Math.ceil(filteredPickerImages.value.length / pickerPageSize)),
);
const pickerImages = computed(() =>
    filteredPickerImages.value.slice(
        (imagePickerPage.value - 1) * pickerPageSize,
        imagePickerPage.value * pickerPageSize,
    ),
);
watch(imagePickerQuery, () => (imagePickerPage.value = 1));
watch(
    pickerPageCount,
    (count) => (imagePickerPage.value = Math.min(imagePickerPage.value, count)),
);
watch(showImagePicker, async (open) => {
    await nextTick();
    const dialog = imagePickerDialog.value;
    if (!dialog) return;
    if (open && slideshowDraft.value) {
        if (!dialog.open) dialog.showModal();
        imagePickerSearch.value?.focus();
    } else if (dialog.open) dialog.close();
});
function openImagePicker() {
    imagePickerQuery.value = "";
    imagePickerPage.value = 1;
    showImagePicker.value = true;
}
function closePickerOnBackdrop(event) {
    if (event.target !== event.currentTarget) return;
    const rect = event.currentTarget.getBoundingClientRect();
    if (
        event.clientX < rect.left ||
        event.clientX > rect.right ||
        event.clientY < rect.top ||
        event.clientY > rect.bottom
    )
        showImagePicker.value = false;
}
function imageUrl(asset) {
    return asset?.source === "r2"
        ? `/studio/media/assets/${asset.id}/file`
        : asset?.url;
}
function editSlideshow(asset = null) {
    showImagePicker.value = false;
    mutationVersion++;
    slideshowDraft.value = asset
        ? {
              id: asset.id,
              title: asset.title,
              images: [...asset.metadata.image_ids],
              ...asset.metadata,
          }
        : {
              title: "",
              images: [],
              interval: 8,
              automatic: true,
              loop: true,
              transition: "fade",
          };
    slideshowBaseline.value = JSON.stringify(slideshowDraft.value);
    addingItem.value = false;
}
function cancelSlideshowEdit() {
    if (selected.value?.kind === "slideshow") {
        groupName.value = savedGroupName.value;
        renaming.value = false;
        editSlideshow(selected.value);
    } else slideshowDraft.value = null;
}
function moveSlide(index, offset) {
    const images = slideshowDraft.value.images,
        target = index + offset;
    if (target < 0 || target >= images.length) return;
    const [image] = images.splice(index, 1);
    images.splice(target, 0, image);
}
async function saveSlideshow() {
    working.value = true;
    mutationVersion++;
    error.value = "";
    try {
        if (!groupName.value.trim()) throw Error("Enter a slideshow name.");
        await ensureGroup();
        if (
            activeGroup.value &&
            groupName.value.trim() !== savedGroupName.value
        ) {
            const group = await api(
                `/studio/media/groups/${groupId.value}`,
                "PATCH",
                { name: groupName.value.trim() },
            );
            groups.value = groups.value.map((row) =>
                row.id === group.id ? group : row,
            );
            savedGroupName.value = group.name;
        }
        const draft = slideshowDraft.value;
        const asset = await api(
            draft.id
                ? `/studio/media/slideshows/${draft.id}`
                : "/studio/media/slideshows",
            draft.id ? "PUT" : "POST",
            {
                ...draft,
                title: groupName.value.trim(),
                group_id: groupId.value,
            },
        );
        assets.value = [
            asset,
            ...assets.value.filter((a) => a.id !== asset.id),
        ];
        selectedId.value = asset.id;
        editSlideshow(asset);
        renaming.value = false;
        flash("Slideshow saved. Send it to Live to apply changes.");
        await prepareSelected();
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
async function chooseSlideUploads(event) {
    const files = Array.from(event.target.files || []);
    event.target.value = "";
    if (
        !slideshowDraft.value ||
        files.length + slideshowDraft.value.images.length > 100
    ) {
        error.value = "A slideshow can contain up to 100 images.";
        return;
    }
    for (const file of files) {
        if (!file.type.startsWith("image/")) {
            error.value = "Choose images for your slideshow.";
            break;
        }
        const asset = await prepareUpload(file);
        if (!asset) break;
    }
}
async function prepareUpload(file) {
    optimising.value = true;
    working.value = true;
    uploadTitle.value = file.name;
    const originalBytes = file.size;
    try {
        const optimised = await optimiseImage(file);
        uploadFile.value = optimised;
        uploadAsset.value = null;
        const asset = await upload(optimised);
        if (asset && optimised.size < originalBytes)
            flash(
                `Uploaded · ${Math.round((1 - optimised.size / originalBytes) * 100)}% smaller`,
            );
        return asset;
    } finally {
        optimising.value = false;
        working.value = false;
    }
}
let prepareChain = Promise.resolve();
let preparationErrorId = null;
async function prepareSelected() {
    const id = selected.value?.id;
    if (!props.active || !id || selected.value.status !== "ready") return;
    prepareChain = prepareChain
        .catch(() => {})
        .then(async () => {
            if (!props.active || selected.value?.id !== id) return;
            preparing.value = true;
            if (preparationErrorId) {
                error.value = "";
                preparationErrorId = null;
            }
            try {
                const state = await api("/studio/media/prepare", "POST", {
                    asset_id: id,
                });
                if (props.active && selected.value?.id === id)
                    emit("live", state);
            } catch (e) {
                if (!props.active || selected.value?.id !== id) return;
                if (e.status === 404) {
                    // Another tab/team member or library cleanup removed it.
                    // Drop the stale selection instead of surfacing model IDs.
                    assets.value = assets.value.filter(
                        (asset) => asset.id !== id,
                    );
                    if (slideshowDraft.value?.id === id)
                        slideshowDraft.value = null;
                    selectedId.value = rows.value[0]?.id || "";
                    error.value = "";
                    preparationErrorId = null;
                    flash(
                        "This item is no longer in the library. Choose another item.",
                    );
                    await load(true);
                } else {
                    preparationErrorId = id;
                    error.value =
                        "Could not prepare this item. Try again or choose another item.";
                }
            } finally {
                preparing.value = false;
            }
        });
    return prepareChain;
}

const liveSlide = computed(() =>
    selectedLive.value
        ? slideshowIndex(
              liveBackground.value,
              now.value + (props.clockOffset || 0),
          ) + 1
        : 1,
);

const previewPlaying = ref(false),
    previewPosition = ref(0),
    previewAnchor = ref(Date.now()),
    page = ref(props.memory.page || 1),
    pages = ref(1),
    fit = computed(() => props.previewFit),
    loop = ref(false),
    volume = ref(1),
    now = ref(Date.now()),
    seek = ref(0),
    pageWindow = ref(0);
let request,
    clockTimer,
    noticeTimer,
    sharedTimer,
    fetching = false,
    mutationVersion = 0;
const all = computed(() => assets.value);
const sectionAssets = computed(() =>
    all.value.filter((a) =>
        props.kind === "file"
            ? ["pdf", "slides", "docx", "presentation"].includes(a.kind)
            : ["video", "image", "slideshow"].includes(a.kind),
    ),
);
const sectionGroups = computed(() =>
    groups.value.filter((g) =>
        props.kind === "file"
            ? g.kind === "file"
            : ["video", "image", "slideshow"].includes(g.kind),
    ),
);
const activeGroup = computed(() =>
    sectionGroups.value.find((g) => g.id === groupId.value),
);
const groupKind = computed(() =>
    groupDraft.value
        ? draftKind.value
        : activeGroup.value?.kind || draftKind.value,
);
const typeLabel = (type) =>
    ({ video: "Video", image: "Image", slideshow: "Slideshow", file: "File" })[
        type
    ] || "Media";
const groupKey = groupId;
function matchesKind(asset, type) {
    return type === "file"
        ? ["pdf", "slides", "docx", "presentation"].includes(asset.kind)
        : asset.kind === type;
}
const groupChoices = sectionGroups;
const moveChoices = computed(() =>
    groupChoices.value.filter((g) => matchesKind(selected.value || {}, g.kind)),
);
const filteredGroups = computed(() =>
    groupChoices.value.filter(
        (g) =>
            g.name.toLowerCase().includes(query.value.toLowerCase()) ||
            sectionAssets.value.some(
                (a) =>
                    a.group_id === g.id &&
                    matchesKind(a, g.kind) &&
                    a.title.toLowerCase().includes(query.value.toLowerCase()),
            ),
    ),
);
const rows = computed(() =>
    groupDraft.value
        ? []
        : sectionAssets.value.filter(
              (a) =>
                  (a.group_id || "") === groupId.value &&
                  matchesKind(a, groupKind.value),
          ),
);
function groupCount(key) {
    const group = groupChoices.value.find((g) => g.id === key);
    return sectionAssets.value.filter(
        (a) => a.group_id === key && matchesKind(a, group?.kind),
    ).length;
}
function newGroup(type = props.kind === "file" ? "file" : groupKind.value) {
    fileFlow.value = "";
    wordEditor.value = false;
    renaming.value = true;
    mutationVersion++;
    showGroupTypes.value = false;
    draftKind.value = type;
    linkKind.value = type === "file" ? "pdf" : type;
    slideshowDraft.value = null;
    groupDraft.value = true;
    groupId.value = "";
    groupName.value = "";
    savedGroupName.value = "";
    selectedId.value = "";
    addingItem.value = type !== "slideshow";
    title.value = "";
    link.value = "";
    if (type === "slideshow") editSlideshow();
}
function chooseGroup(key) {
    fileFlow.value = "";
    wordEditor.value = false;
    renaming.value = false;
    slideshowDraft.value = null;
    groupDraft.value = false;
    groupId.value = key;
    draftKind.value = activeGroup.value?.kind || "video";
    linkKind.value = draftKind.value === "file" ? "pdf" : draftKind.value;
    groupName.value = activeGroup.value?.name || "";
    savedGroupName.value = groupName.value;
    renaming.value = false;
    selectedId.value = rows.value[0]?.id || "";
    editingItem.value = false;
    if (selected.value?.kind === "slideshow") editSlideshow(selected.value);
    addingItem.value = !rows.value.length && groupKind.value !== "slideshow";
    if (!rows.value.length && groupKind.value === "slideshow") editSlideshow();
}
function addItem() {
    fileFlow.value = "";
    if (groupKind.value === "slideshow") editSlideshow();
    else addingItem.value = !addingItem.value;
}
function selectCard(asset, event) {
    if (
        working.value ||
        event.target.closest("button, input, select, summary, details, a")
    )
        return;
    selectedId.value = asset.id;
}
function closeGroupTypes(event) {
    if (!event.target.closest(".media-create-menu"))
        showGroupTypes.value = false;
    for (const menu of workspace.value?.querySelectorAll(
        ".media-row-actions[open]",
    ) || []) {
        if (!menu.contains(event.target)) menu.open = false;
    }
}
function closeMediaMenus(event) {
    if (event.key !== "Escape") return;
    showGroupTypes.value = false;
    for (const menu of workspace.value?.querySelectorAll(
        ".media-row-actions[open]",
    ) || []) {
        menu.open = false;
    }
}
function cancelGroupEdit() {
    groupName.value = savedGroupName.value;
    renaming.value = false;
    error.value = "";
}
async function ensureGroup() {
    if (!groupDraft.value) {
        if (!activeGroup.value) throw Error("Choose a group before adding an item.");
        return;
    }
    if (!groupName.value.trim())
        throw Error("Enter a group name before adding an item.");
    mutationVersion++;
    const group = await api("/studio/media/groups", "POST", {
        name: groupName.value.trim(),
        kind: groupKind.value,
    });
    groups.value.push(group);
    groupId.value = group.id;
    groupDraft.value = false;
    groupName.value = group.name;
    savedGroupName.value = group.name;
}
async function saveGroup() {
    working.value = true;
    mutationVersion++;
    error.value = "";
    try {
        if (groupDraft.value) await ensureGroup();
        else if (activeGroup.value) {
            const updated = await api(
                `/studio/media/groups/${groupId.value}`,
                "PATCH",
                { name: groupName.value.trim() },
            );
            groups.value = groups.value.map((g) =>
                g.id === updated.id ? updated : g,
            );
            savedGroupName.value = updated.name;
        }
        renaming.value = false;
        flash("Group saved.");
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
async function toggleVideoAudio(asset) {
    working.value = true;
    try {
        const saved = await api(`/studio/media/assets/${asset.id}/metadata`, "PATCH", {
            mute_on_take: !asset.metadata?.mute_on_take,
        });
        assets.value = assets.value.map(row => row.id === saved.id ? saved : row);
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
async function sendAsset(asset) {
    selectedId.value = asset.id;
    await nextTick();
    emit("send");
}
async function removeGroup() {
    const group = activeGroup.value;
    const count = all.value.filter(
        (asset) => asset.group_id === group.id,
    ).length;
    if (
        !confirm(
            `Delete “${group.name}” and all ${count} items inside it? This cannot be undone.`,
        )
    )
        return;
    working.value = true;
    try {
        mutationVersion++;
        await api(`/studio/media/groups/${group.id}`, "DELETE", {
            delete_items: true,
            expected_count: count,
        });
        assets.value = assets.value.filter(
            (asset) => asset.group_id !== group.id,
        );
        groups.value = groups.value.filter((g) => g.id !== group.id);
        wordEditor.value = false;
        selectedId.value = "";
        draftKind.value = group.kind;
        const next = groups.value.find((g) => g.kind === group.kind);
        if (next) chooseGroup(next.id);
        else newGroup();
    } catch (e) {
        working.value = false;
        await load();
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
async function moveToGroup(event) {
    mutationVersion++;
    const asset = selected.value;
    const id = event.target.value;
    try {
        await api(`/studio/media/assets/${asset.id}/group`, "PATCH", {
            group_id: id,
        });
        asset.group_id = id;
        groupId.value = id;
    } catch (e) {
        error.value = e.message;
        event.target.value = asset.group_id;
    }
}
const selected = computed(() =>
    rows.value.find((a) => a.id === selectedId.value),
);
const liveBackground = computed(() => props.live?.background);
const selectedLive = computed(
    () => selected.value && liveBackground.value?.id === selected.value.id,
);
const liveDuration = computed(() =>
    liveBackground.value?.kind === "slideshow"
        ? liveBackground.value.metadata.slides.length *
          liveBackground.value.metadata.interval
        : liveBackground.value?.metadata?.duration || 0,
);
const livePosition = computed(() =>
    selectedLive.value
        ? mediaPosition(
              liveBackground.value,
              now.value + (props.clockOffset || 0),
              liveDuration.value,
          )
        : 0,
);
const livePlaying = computed(
    () =>
        !!liveBackground.value?.playing &&
        (!liveDuration.value ||
            liveBackground.value.loop ||
            livePosition.value < liveDuration.value - 0.08),
);
const sourceUrl = computed(() =>
    selected.value?.source === "r2"
        ? `/studio/media/assets/${selected.value.id}/file`
        : selected.value?.url,
);
const preview = computed(() =>
    selected.value?.status === "ready" &&
    !selected.value.metadata?.native_summary
        ? {
              ...selected.value,
              keep_graphics: keepGraphics.value,
              url: sourceUrl.value,
              metadata:
                  selected.value.kind === "slideshow"
                      ? {
                            ...selected.value.metadata,
                            transition:
                                slideshowDraft.value?.id === selected.value.id
                                    ? slideshowDraft.value.transition
                                    : selected.value.metadata.transition,
                            slides: (selected.value.metadata.image_ids || [])
                                .map((id) => {
                                    const image = assets.value.find(
                                        (a) => a.id === id,
                                    );
                                    return image
                                        ? { ...image, url: imageUrl(image) }
                                        : null;
                                })
                                .filter(Boolean),
                        }
                      : selected.value.metadata,
              page: page.value,
              fit: fit.value,
              playing: previewPlaying.value,
              position: previewPosition.value,
              anchor_at: previewAnchor.value,
              loop: loop.value,
              volume: volume.value,
              muted: false,
          }
        : null,
);
watch(
    () => selected.value?.metadata?.native_summary,
    async (summary) => {
        if (!summary || selected.value?.kind !== "presentation") return;
        const id = selected.value.id;
        try {
            const { presenter_notes, ...asset } = await api(`/studio/word-slides/${id}`);
            if (selected.value?.id === id)
                assets.value = assets.value.map((row) =>
                    row.id === id ? asset : row,
                );
        } catch (e) {
            error.value = e.message;
        }
    },
    { immediate: true },
);
const transitionNeedsSave = computed(
    () =>
        selected.value?.kind === "slideshow" &&
        slideshowDraft.value?.id === selected.value.id &&
        slideshowDraft.value.transition !== selected.value.metadata.transition,
);
const ready = computed(
    () =>
        !!selected.value &&
        selected.value.status === "ready" &&
        !transitionNeedsSave.value &&
        !working.value &&
        !wordEditor.value &&
        !selected.value.metadata?.native_summary,
);
const pageNumbers = computed(() =>
    Array.from(
        { length: Math.min(12, Math.max(0, pages.value - pageWindow.value)) },
        (_, i) => pageWindow.value + i + 1,
    ),
);
watch(
    preview,
    (value) => {
        if (!wordEditor.value) emit("preview", value);
    },
    {
        deep: true,
        immediate: true,
    },
);
watch(ready, (value) => emit("ready", value), { immediate: true });
watch(
    [
        selectedId,
        query,
        page,
        groupId,
        groupDraft,
        groupKind,
        groupName,
        savedGroupName,
        title,
        link,
        addingItem,
        linkKind,
    ],
    () =>
        Object.assign(props.memory, {
            groupId: groupId.value,
            groupDraft: groupDraft.value,
            groupKind: groupKind.value,
            groupName: groupName.value,
            savedGroupName: savedGroupName.value,
            title: title.value,
            link: link.value,
            addingItem: addingItem.value,
            linkKind: linkKind.value,
            selectedId: selectedId.value,
            query: query.value,
            page: page.value,
        }),
);
watch(
    () => props.active,
    (active) => {
        if (active) {
            load(true);
            void prepareSelected();
        }
        if (!active && previewPlaying.value) {
            previewPosition.value = mediaPosition(preview.value);
            previewAnchor.value = Date.now();
            previewPlaying.value = false;
        }
    },
);
let previewSession = 0;
let previousSelection = props.memory.selectedId || "";
watch(
    () => selected.value?.id,
    (id) => {
        previewSession++;
        if (preparationErrorId && id !== preparationErrorId) {
            error.value = "";
            preparationErrorId = null;
        }
        if (!id) return;
        const asset = selected.value;
        if (asset.kind !== "presentation") wordEditor.value = false;
        editingItem.value = false;
        if (asset.kind === "slideshow" && slideshowDraft.value?.id !== id)
            editSlideshow(asset);
        else if (asset.kind !== "slideshow") slideshowDraft.value = null;
        previewPlaying.value = false;
        previewPosition.value = 0;
        previewAnchor.value = Date.now();
        if (id !== previousSelection) page.value = 1;
        previousSelection = id;
        pages.value =
            asset?.kind === "slideshow"
                ? asset.metadata.image_ids.length
                : asset?.metadata?.pages || 1;
        loop.value = asset?.metadata?.loop || false;
        void prepareSelected();
        page.value = Math.max(1, Math.min(page.value, pages.value));
        if (asset.kind === "slideshow")
            previewPosition.value = (page.value - 1) * asset.metadata.interval;
        pageWindow.value = 0;
        seek.value = 0;
    },
);
function flash(message) {
    notice.value = message;
    clearTimeout(noticeTimer);
    noticeTimer = setTimeout(() => (notice.value = ""), 4000);
}
function clock(seconds) {
    seconds = Math.max(0, Math.floor(seconds || 0));
    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, "0")}`;
}
function reconcile(previous, incoming) {
    const known = new Map(previous.map((row) => [row.id, row]));
    return incoming.map((row) =>
        row.kind === "presentation" &&
        row.metadata?.native_summary &&
        known.has(row.id) &&
        known.get(row.id)?.updated_at === row.updated_at &&
        known.get(row.id)?.metadata?.revision === row.metadata.revision
            ? known.get(row.id)
            : JSON.stringify(known.get(row.id)) === JSON.stringify(row)
              ? known.get(row.id)
              : row,
    );
}
let landingGroup = props.landing?.group;
async function load(silent = false) {
    if (
        fetching ||
        (silent &&
            (renaming.value || slideshowDraft.value || editingItem.value))
    )
        return;
    fetching = true;
    if (!silent) {
        loading.value = true;
        error.value = "";
    }
    const version = mutationVersion;
    try {
        const data = await api("/studio/media", "GET", undefined, {
            signal: AbortSignal.timeout(10000),
        });
        cloudReady.value = data.cloud_ready;
        maxUpload.value = data.max_upload_bytes;
        if (
            version !== mutationVersion ||
            working.value ||
            uploading.value ||
            (silent &&
                (renaming.value || slideshowDraft.value || editingItem.value))
        )
            return;
        assets.value = reconcile(assets.value, data.assets);
        groups.value = reconcile(groups.value, data.groups || []);
        if (landingGroup) {
            const group = sectionGroups.value.find(entry => entry.id === landingGroup);
            landingGroup = null;
            if (group) {
                chooseGroup(group.id);
                const asset = rows.value.find(entry => entry.id === props.landing.item);
                if (asset) {
                    selectedId.value = asset.id;
                    await nextTick();
                    const index = Number(props.landing.index);
                    if (Number.isInteger(index) && index >= 0 && index < pages.value) {
                        page.value = index + 1;
                        pageWindow.value = Math.floor(index / 12) * 12;
                        if (asset.kind === "slideshow") previewPosition.value = index * asset.metadata.interval;
                    }
                }
            }
        }
        if (groupDraft.value) return;
        if (!groupId.value) {
            const restored = sectionAssets.value.find((asset) => asset.id === selectedId.value);
            if (!restored) {
                newGroup();
                return;
            }
            groupId.value = restored.group_id;
            groupName.value = savedGroupName.value = activeGroup.value?.name || "";
        }
        if (!activeGroup.value) {
            groupDraft.value = true;
            selectedId.value = "";
            error.value =
                "This group was removed by another team member. Save your group to keep editing.";
            return;
        }
        if (
            !renaming.value &&
            (!groupName.value || groupName.value === savedGroupName.value)
        ) {
            groupName.value = activeGroup.value?.name || "";
            savedGroupName.value = groupName.value;
            renaming.value = false;
        }
        if (!wordEditor.value && !rows.value.some((a) => a.id === selectedId.value))
            selectedId.value = rows.value[0]?.id || "";
        if (selected.value?.kind === "slideshow" && !slideshowDraft.value)
            editSlideshow(selected.value);
    } catch (e) {
        if (!silent) error.value = e.message;
    } finally {
        fetching = false;
        if (!silent) loading.value = false;
    }
}
async function addLink() {
    mutationVersion++;
    working.value = true;
    error.value = "";
    try {
        await ensureGroup();
        const asset = await api("/studio/media/assets", "POST", {
            group_id: groupId.value,
            title: title.value.trim(),
            kind: groupKind.value === "file" ? linkKind.value : groupKind.value,
            url: link.value.trim(),
        });
        assets.value.unshift(asset);
        selectedId.value = asset.id;
        addingItem.value = false;
        link.value = "";
        title.value = "";
        flash("Link added.");
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
function mime(file) {
    return (
        file.type ||
        {
            mp4: "video/mp4",
            webm: "video/webm",
            jpg: "image/jpeg",
            jpeg: "image/jpeg",
            png: "image/png",
            webp: "image/webp",
            pdf: "application/pdf",
        }[file.name.split(".").pop().toLowerCase()] ||
        ""
    );
}
async function metadata(file) {
    const type = mime(file);
    if (type === "application/pdf") return { pages: await inspectPdf(file) };
    if (type.startsWith("video/"))
        return new Promise((resolve) => {
            const el = document.createElement("video"),
                url = URL.createObjectURL(file);
            let timer;
            const done = () => {
                clearTimeout(timer);
                const duration = Number.isFinite(el.duration)
                    ? el.duration
                    : null;
                el.removeAttribute("src");
                el.load();
                URL.revokeObjectURL(url);
                resolve({ duration });
            };
            el.preload = "metadata";
            el.onloadedmetadata = done;
            el.onerror = done;
            timer = setTimeout(done, 6000);
            el.src = url;
        });
    return {};
}
async function chooseUpload(event) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (file) await prepareUpload(file);
}
async function resizeDocument(event) {
    if (!selected.value || working.value) return;
    working.value = true;
    error.value = "";
    try {
        const asset = await api(
            `/studio/documents/${selected.value.id}/size`,
            "PATCH",
            { font_size: Number(event.target.value) },
        );
        assets.value = assets.value.map((a) => (a.id === asset.id ? asset : a));
        pages.value = asset.metadata.pages;
        page.value = 1;
        await prepareSelected();
        flash("Pages updated. Send to Live to apply the new text size.");
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
async function upload(localFile) {
    const file = localFile instanceof File ? localFile : uploadFile.value;
    if (!file) return;
    if (uploadFile.value !== file) uploadAsset.value = null;
    uploadFile.value = file;
    error.value = "";
    uploading.value = true;
    working.value = true;
    progress.value = 0;
    try {
        mutationVersion++;
        const expectedKind =
            groupKind.value === "slideshow" ? "image" : groupKind.value;
        const actualKind = mime(file).startsWith("video/")
            ? "video"
            : mime(file).startsWith("image/")
              ? "image"
              : "file";
        if (actualKind !== expectedKind)
            throw Error(
                `Choose ${expectedKind === "image" ? "an" : "a"} ${expectedKind} file for this group.`,
            );
        if (props.kind === "file") {
            const extension = fileExtensions[fileFlow.value];
            if (extension && !file.name.toLowerCase().endsWith(extension))
                throw Error("Choose a " + extension + " file for this workflow.");
            if (groupDraft.value && !groupName.value.trim())
                groupName.value = file.name.replace(/\.[^.]+$/, "").slice(0, 160);
        }
        await ensureGroup();
        if (file.size > maxUpload.value)
            throw Error(
                `Choose a file smaller than ${Math.round(maxUpload.value / 1048576)} MB.`,
            );
        if (props.kind === "file" && /\.(docx|pptx)$/i.test(file.name)) {
            const body = new FormData();
            body.append("document", file);
            body.append("group_id", groupId.value);
            const asset = await api("/studio/documents", "POST", body);
            assets.value.unshift(asset);
            selectedId.value = asset.id;
            addingItem.value = false;
            uploadFile.value = null;
            flash("Document prepared. Select a page and send it to Live.");
            return asset;
        }
        const meta = await metadata(file);
        const type = mime(file);
        const signed = uploadAsset.value
            ? await api(
                  `/studio/media/assets/${uploadAsset.value.id}/resume`,
                  "POST",
              )
            : await api("/studio/media/uploads", "POST", {
                  group_id: groupId.value,
                  title: (uploadTitle.value || file.name).slice(0, 160),
                  content_type: type,
                  size: file.size,
              });
        uploadAsset.value = signed.asset;
        if (!assets.value.some((a) => a.id === signed.asset.id))
            assets.value.unshift(signed.asset);
        await new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            request = xhr;
            xhr.open("PUT", signed.url);
            xhr.timeout = 30 * 60 * 1000;
            for (const [name, value] of Object.entries(signed.headers || {}))
                xhr.setRequestHeader(
                    name,
                    Array.isArray(value) ? value.join(",") : String(value),
                );
            xhr.upload.onprogress = (e) => {
                if (e.lengthComputable)
                    progress.value = Math.round((e.loaded / e.total) * 100);
            };
            xhr.onload = () =>
                xhr.status >= 200 && xhr.status < 300
                    ? resolve()
                    : reject(
                          Error(
                              "R2 rejected the upload. Check the bucket credentials and CORS policy, then retry.",
                          ),
                      );
            xhr.onerror = () =>
                reject(
                    Error(
                        "Upload could not reach R2. Check the connection and bucket CORS policy.",
                    ),
                );
            xhr.ontimeout = () =>
                reject(
                    Error(
                        "The upload timed out. Retry on a stable connection.",
                    ),
                );
            xhr.onabort = () =>
                reject(
                    Error(
                        "Upload cancelled. You can retry or remove the unfinished item.",
                    ),
                );
            xhr.send(file);
        });
        const asset = await api(
            `/studio/media/assets/${signed.asset.id}/complete`,
            "POST",
            meta,
        );
        assets.value = assets.value.map((a) => (a.id === asset.id ? asset : a));
        groupId.value = asset.group_id || "";
        if (!slideshowDraft.value) selectedId.value = asset.id;
        addingItem.value = false;
        uploadFile.value = null;
        uploadAsset.value = null;
        flash("File uploaded.");
        if (
            slideshowDraft.value &&
            !slideshowDraft.value.images.includes(asset.id)
        )
            slideshowDraft.value.images.push(asset.id);
        return asset;
    } catch (e) {
        error.value = e.message;
    } finally {
        request = null;
        uploading.value = false;
        working.value = false;
    }
}
const previewDuration = computed(() =>
    selected.value?.kind === "slideshow"
        ? selected.value.metadata.image_ids.length *
          selected.value.metadata.interval
        : selected.value?.metadata?.duration || 0,
);
function currentPreviewTime() {
    if (selected.value?.kind === "video" && props.playerProgress?.id === selected.value.id &&
        props.playerProgress.anchor === previewAnchor.value)
        return props.playerProgress.time;
    return mediaPosition(preview.value, Date.now(), previewDuration.value);
}
function pausePreview() {
    previewPosition.value = currentPreviewTime();
    previewAnchor.value = Date.now();
    previewPlaying.value = false;
}
watch(page, (value) => {
    if (selected.value?.kind === "slideshow") {
        previewPosition.value =
            (Math.max(1, Math.min(value || 1, pages.value)) - 1) *
            selected.value.metadata.interval;
        previewAnchor.value = Date.now();
    }
});
watch(selectedLive, (live) => {
    if (live && selected.value?.kind === "slideshow") pausePreview();
});
function togglePreview(requested) {
    const position = currentPreviewTime();
    const ended = previewDuration.value > 0 && position >= previewDuration.value - 0.08;
    previewSession++;
    previewPosition.value = ended ? 0 : position;
    previewAnchor.value = Date.now();
    previewPlaying.value = typeof requested === "boolean" ? requested : ended || !previewPlaying.value;
}
function previewSeek(position = seek.value) {
    const value = typeof position === "number" ? position : Number(seek.value);
    previewSession++;
    seek.value = value;
    previewPosition.value = value;
    previewAnchor.value = Date.now();
}
let pendingHandover;
function confirmHandover(background) {
    if (!pendingHandover || pendingHandover.request !== background?.take_request_id) return;
    if (pendingHandover.session === previewSession && selected.value?.id === background.id) {
        pausePreview();
        emit("handover");
    }
    pendingHandover = null;
}
watch(liveBackground, confirmHandover);
async function publish(composition, request) {
    if (!ready.value)
        throw Error(
            "Choose an available file or public link before sending to Live.",
        );
    const asset = selected.value;
    const start = currentPreviewTime();
    if (request) pendingHandover = { session: previewSession, request };
    const result = await api("/studio/media/live", "POST", {
        composition,
        ...(request ? { take_request_id: request } : {}),
        asset_id: selected.value.id,
        keep_graphics: keepGraphics.value,
        playing:
            selected.value.kind === "video" ||
            (selected.value.kind === "slideshow" &&
                selected.value.metadata.automatic),
        page: page.value,
        position: asset.kind === "video" && previewDuration.value && start >= previewDuration.value - 0.08 ? 0 : start,
        fit: fit.value,
        loop: loop.value,
        volume: volume.value,
    });
    confirmHandover(result.background);
    if (selected.value?.id === asset.id && asset.kind === "slideshow") pausePreview();
    return result;
}
async function control(action, extra = {}) {
    if (!selectedLive.value) return;
    working.value = true;
    error.value = "";
    try {
        const state = await api("/studio/media/live", "PATCH", {
            asset_id: selected.value.id,
            playback_id: liveBackground.value.playback_id,
            action,
            ...extra,
        });
        emit("live", state);
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
async function stop() {
    working.value = true;
    try {
        emit("live", await api("/studio/media/live", "DELETE", { playback_id: liveBackground.value.playback_id }));
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
async function remove() {
    mutationVersion++;
    const asset = selected.value;
    if (!asset) return;
    if (
        !confirm(
            `Permanently delete “${asset.title}” from this library${asset.source === "r2" ? " and its uploaded file" : ""}? This cannot be undone.`,
        )
    )
        return;
    working.value = true;
    try {
        await api(`/studio/media/assets/${asset.id}`, "DELETE");
        assets.value = assets.value.filter((a) => a.id !== asset.id);
        selectedId.value = rows.value[0]?.id || "";
    } catch (e) {
        working.value = false;
        await load();
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
async function startRename(asset) {
    if (working.value) return;
    selectedId.value = asset.id;
    await nextTick();
    itemTitle.value = asset.title;
    editingItem.value = asset.id;
    mutationVersion++;
    await nextTick();
    const input = Array.isArray(renameInput.value)
        ? renameInput.value[0]
        : renameInput.value;
    input?.focus();
    input?.select();
}
async function saveItemName() {
    const id = editingItem.value;
    if (!id || working.value) return;
    const title = itemTitle.value.trim();
    if (
        !title ||
        assets.value.find((asset) => asset.id === id)?.title === title
    ) {
        editingItem.value = false;
        return;
    }
    working.value = true;
    mutationVersion++;
    try {
        const asset = await api(`/studio/media/assets/${id}`, "PATCH", {
            title,
        });
        assets.value = assets.value.map((row) => (row.id === id ? asset : row));
        editingItem.value = false;
        flash("Name saved.");
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
function addWorkspaceImage(image) {
    if (
        !slideshowDraft.value ||
        !availableImages.value.some((row) => row.id === image.id) ||
        slideshowDraft.value.images.includes(image.id) ||
        slideshowDraft.value.images.length >= 100
    )
        return;
    slideshowDraft.value.images.push(image.id);
}
function leave(event) {
    if (
        uploading.value ||
        optimising.value ||
        (slideshowDraft.value &&
            JSON.stringify(slideshowDraft.value) !== slideshowBaseline.value) ||
        (renaming.value && groupName.value !== savedGroupName.value) ||
        editingItem.value
    ) {
        event.preventDefault();
        event.returnValue = "";
    }
}
const presenterMode = ref("off");
watch([() => props.active, selectedId, () => liveBackground.value?.playback_id, wordEditor], () => {
    presenterMode.value = "off";
});
function presenterKey(event) {
    if (presenterMode.value === "off" || !props.active || wordEditor.value || props.busy ||
        event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey ||
        event.target?.isContentEditable || event.target?.closest?.("input, textarea, select, [role=textbox]") ||
        document.querySelector("dialog[open], [aria-modal=true]")) return;
    if (!["pdf", "docx", "presentation"].includes(selected.value?.kind)) return;
    const delta = { PageDown: 1, ArrowRight: 1, PageUp: -1, ArrowLeft: -1 }[event.key];
    if (!delta) return;
    event.preventDefault();
    if (event.repeat || working.value) return;
    const toLive = presenterMode.value === "live";
    if (toLive && !selectedLive.value) return;
    const current = Number(toLive ? liveBackground.value.page : page.value) || 1;
    const last = toLive ? liveBackground.value.metadata?.pages || pages.value : pages.value;
    const next = current + delta;
    if (next < 1 || next > last) return;
    if (toLive) void control("page", { page: next });
    else {
        page.value = next;
        pageWindow.value = Math.floor((next - 1) / 12) * 12;
    }
}
onMounted(() => {
    load();
    clockTimer = setInterval(() => (now.value = Date.now()), 500);
    sharedTimer = setInterval(() => {
        if (
            props.active &&
            !working.value &&
            !uploading.value &&
            !optimising.value &&
            !slideshowDraft.value &&
            !document.hidden
        )
            void load(true);
    }, 5000);
    window.addEventListener("beforeunload", leave);
    document.addEventListener("click", closeGroupTypes);
    document.addEventListener("keydown", closeMediaMenus);
    document.addEventListener("keydown", presenterKey);
});
onBeforeUnmount(() => {
    request?.abort();
    clearInterval(clockTimer);
    clearInterval(sharedTimer);
    clearTimeout(noticeTimer);
    window.removeEventListener("beforeunload", leave);
    document.removeEventListener("click", closeGroupTypes);
    document.removeEventListener("keydown", closeMediaMenus);
    document.removeEventListener("keydown", presenterKey);
});
function rememberMetadata(data) {
    const asset = all.value.find((a) => a.id === data.id);
    if (!asset) return;
    const meta = {};
    if (Number.isFinite(data.duration) && data.duration > 0)
        meta.duration = data.duration;
    if (Number.isInteger(data.pages) && data.pages > 0) meta.pages = data.pages;
    if (!Object.keys(meta).some((key) => asset.metadata?.[key] !== meta[key]))
        return;
    mutationVersion++;
    asset.metadata = { ...(asset.metadata || {}), ...meta };
    if (asset.id === selectedId.value && meta.pages) pages.value = meta.pages;
    if (asset.source !== "r2")
        api(`/studio/media/assets/${asset.id}/metadata`, "PATCH", meta).catch(
            () => {},
        );
}
defineExpose({ publish, rememberMetadata, togglePreview, previewSeek });
</script>
<template>
    <div ref="workspace" class="media-workspace">
        <aside class="library panel">
            <OpenInCompanion :library="kind === 'file' ? 'documents' : 'media'"
                :context="groupDraft ? {} : { group: groupId, item: selectedId, index: page - 1 }" />
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">YOUR LIBRARY</p>
                    <h2>{{ kind === "file" ? "Files" : "Media" }}</h2>
                </div>
                <span class="count">{{ sectionGroups.length }}</span>
            </div>
            <div
                class="media-library-actions media-create-menu"
                @keydown.esc.stop.prevent="closeCreateMenu"
            >
                <button
                    ref="createMenuButton"
                    class="new-item"
                    :disabled="working"
                    :aria-expanded="showGroupTypes"
                    @click="showGroupTypes = !showGroupTypes"
                >
                    <Plus :size="16" />{{
                        kind === "file" ? "Create" : "Create group"
                    }}
                </button>
                <div
                    v-if="showGroupTypes"
                    class="media-group-types"
                    role="group"
                    :aria-label="
                        kind === 'file' ? 'Create file content' : 'Group type'
                    "
                >
                    <template v-if="kind === 'file'">
                        <button v-for="choice in fileChoices" :key="choice.id" @click="startFileGroup(choice.id)">
                            <component :is="choice.icon" :size="16" />{{ choice.title }}
                        </button>
                        <button @click="startFileGroup()"><FolderOpen :size="16" />Create group</button>
                    </template>
                    <button
                        v-for="type in kind === 'file'
                            ? []
                            : ['video', 'image', 'slideshow']"
                        :key="type"
                        @click="newGroup(type)"
                    >
                        <CuePathGlyph v-if="type === 'video'" name="video" :size="16" />
                        <Image v-else :size="16" />{{ typeLabel(type) }}
                    </button>
                </div>
            </div>
            <input
                ref="fileInput"
                v-if="groupKind !== 'slideshow'"
                type="file"
                class="media-file-input"
                :accept="
                    kind === 'file'
                        ? (fileExtensions[fileFlow] || '.pdf,.pptx,.docx')
                        : groupKind === 'image'
                          ? '.jpg,.jpeg,.png,.webp'
                          : '.mp4,.webm'
                "
                @change="chooseUpload"
            />
            <div class="library-search">
                <Search :size="14" /><input
                    v-model="query"
                    placeholder="Search media…"
                    aria-label="Search media"
                />
            </div>
            <div class="library-items">
                <p v-if="loading" class="media-help">Loading library…</p>
                <button
                    v-for="group in filteredGroups"
                    :key="group.id"
                    class="library-item"
                    :class="{ selected: !groupDraft && groupKey === group.id }"
                    :disabled="working || uploading || optimising"
                    @click="chooseGroup(group.id)"
                >
                    <span class="item-symbol"
                        ><CuePathGlyph v-if="group.kind === 'video' || group.kind === 'file'" :name="group.kind"
                            :variant="!groupDraft && groupKey === group.id ? 'solid' : 'outline'" :size="17" />
                        <component v-else :is="group.kind === 'image' ? Image : FolderOpen" :size="17" /></span>
                    <span class="item-description"
                        ><strong>{{ group.name }}</strong
                        ><small
                            >{{ typeLabel(group.kind) }} ·
                            {{ groupCount(group.id) }}
                            {{
                                groupCount(group.id) === 1 ? "item" : "items"
                            }}</small
                        ></span
                    >
                </button>
            </div>
            <footer class="library-note">
                <span class="tiny-dot"></span
                >{{
                    cloudReady
                        ? "File uploads available"
                        : "File uploads unavailable"
                }}
            </footer>
        </aside>
        <section class="editor panel">
            <ProductionControls />
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">PREPARE</p>
                    <h2>
                        {{
                            groupDraft
                                ? "Create a group"
                                : activeGroup?.name ||
                                  (kind === "file"
                                        ? "Files"
                                        : "Media")
                        }}
                    </h2>
                </div>
            </div>
            <div class="media-group-toolbar" v-if="groupDraft || renaming">
                <label
                    >{{
                        groupKind === "slideshow"
                            ? "Slideshow name"
                            : "Group name"
                    }}<input
                        v-model="groupName"
                        :aria-label="
                            groupKind === 'slideshow'
                                ? 'Slideshow name'
                                : 'Group name'
                        "
                        maxlength="160"
                        placeholder="e.g. Sunday service"
                /></label>
            </div>
            <div v-else-if="groupChoices.length" class="media-group-summary">
                <span>{{ typeLabel(groupKind) }} group</span
                ><button
                    class="text-button"
                    :disabled="!activeGroup"
                    @click="renaming = true"
                >
                    <Pencil :size="14" />Edit group
                </button>
            </div>
            <div
                v-if="selected?.kind === 'slideshow'"
                class="media-toolbar"
                role="toolbar"
                aria-label="Media playback controls"
            >
                <button
                    v-if="['video', 'slideshow'].includes(selected.kind)"
                    class="secondary"
                    :disabled="selected.kind === 'slideshow' && selectedLive"
                    @click="togglePreview"
                >
                    <component
                        :is="previewPlaying ? Pause : Play"
                        :size="14"
                    />{{ previewPlaying ? "Pause preview" : "Play preview" }}
                </button>
            </div>
            <div
                v-if="selectedLive && selected?.kind === 'slideshow'"
                class="media-toolbar"
                role="toolbar"
                aria-label="Live slideshow controls"
            >
                <span
                    >Live {{ liveSlide }} /
                    {{ liveBackground.metadata.slides.length }}</span
                >
                <button
                    class="secondary"
                    :disabled="
                        working || (!liveBackground.loop && liveSlide <= 1)
                    "
                    @click="
                        control('page', {
                            direction: 'reverse',
                            page:
                                liveSlide > 1
                                    ? liveSlide - 1
                                    : liveBackground.metadata.slides.length,
                        })
                    "
                >
                    <SkipBack :size="14" />Previous slide
                </button>
                <button
                    class="secondary"
                    :disabled="
                        working ||
                        (!liveBackground.loop &&
                            liveSlide >= liveBackground.metadata.slides.length)
                    "
                    @click="
                        control('page', {
                            direction: 'forward',
                            page:
                                liveSlide <
                                liveBackground.metadata.slides.length
                                    ? liveSlide + 1
                                    : 1,
                        })
                    "
                >
                    Next slide<SkipForward :size="14" />
                </button>
                <button
                    class="secondary"
                    :disabled="working"
                    @click="control(livePlaying ? 'pause' : 'play')"
                >
                    {{ livePlaying ? "Pause live" : "Play live" }}
                </button>
            </div>
            <div
                v-if="
                    kind === 'file' &&
                    selected?.kind === 'presentation' &&
                    !['ready', 'deleting'].includes(selected.status)
                "
                class="media-toolbar"
            >
                <button
                    v-if="selected?.kind === 'presentation'"
                    class="text-button"
                    @click="wordEditor = true"
                >
                    {{
                        selected.status === "processing"
                            ? "Conversion status"
                            : "Review presentation"
                    }}
                </button>
            </div>
            <div class="editor-scroll">
                <div v-if="kind === 'file' && addingItem" class="file-choices" role="group" aria-label="Choose a file workflow">
                    <button v-for="choice in fileChoices" :key="choice.id" type="button"
                        :aria-pressed="fileFlow === choice.id" :aria-label="choice.title" :disabled="working || uploading || optimising"
                        @click="selectFileFlow(choice.id)">
                        <component :is="choice.icon" :size="20" aria-hidden="true" />
                        <span><strong>{{ choice.title }}</strong><small>{{ choice.note }}</small></span>
                    </button>
                    <button type="button" class="text-button" :aria-pressed="fileFlow === 'link'" :disabled="working || uploading || optimising" @click="selectFileFlow('link')">Add a public PDF or Google Slides link</button>
                </div>
                <div v-if="kind === 'file' && addingItem && fileExtensions[fileFlow]" class="file-upload-flow">
                    <button type="button" class="secondary" :disabled="working || !cloudReady" @click="fileInput.click()">
                        <Upload :size="16" />{{ fileFlow === 'powerpoint' ? 'Choose PowerPoint (.pptx)' : fileFlow === 'pdf' ? 'Choose PDF' : 'Choose Word document' }}
                    </button>
                    <p v-if="!cloudReady" class="field-help">File uploads are unavailable.</p>
                </div>
            <WordSlidesEditor
                v-if="wordEditor"
                :key="selected?.id || 'new-presentation'"
                :asset="selected?.kind === 'presentation' ? selected : null"
                :group-id="groupId"
                :resolve-group="resolveWordGroup"
                :memory="memory"
                @created="wordCreated"
                @cancelled="wordCancelled"
                @saved="wordSaved"
                @preview="emit('preview', $event)"
                @close="closeWord"
            />
            <div v-else>
                <p v-if="error" class="media-notice error" role="alert">
                    {{ error }}
                </p>
                <p
                    v-if="optimising && !uploading"
                    class="field-help"
                    role="status"
                >
                    Optimising image…
                </p>
                <p v-if="preparing" class="field-help" role="status">
                    Preparing output…
                </p>
                <div v-if="uploading" class="media-upload">
                    <progress
                        :value="progress"
                        max="100"
                        aria-label="Upload progress"
                    ></progress
                    ><span>{{ progress }}% · uploading</span
                    ><button class="text-button" @click="request?.abort()">
                        Cancel upload
                    </button>
                </div>
                <button
                    v-if="uploadFile && !uploading"
                    class="secondary"
                    @click="upload()"
                >
                    <RefreshCw :size="14" />Retry upload
                </button>
                <div class="media-library-content">
                    <div class="field-row" v-if="!slideshowDraft && !(kind === 'file' && groupDraft)">
                        <h3>
                            {{
                                groupKind === "file"
                                    ? "Files"
                                    : groupKind === "slideshow"
                                      ? "Slideshows"
                                      : groupKind === "image"
                                        ? "Images"
                                        : "Videos"
                            }}
                            <small>{{ rows.length }}</small>
                        </h3>
                        <button class="text-button" @click="addItem">
                            <Plus :size="14" />Add item
                        </button>
                    </div>
                    <p class="field-help" v-if="!slideshowDraft && rows.length">
                        Click to preview. Double-click a name or press F2 to
                        rename.
                    </p>
                    <div class="media-items" v-if="!slideshowDraft">
                        <div
                            v-for="asset in rows"
                            :key="asset.id"
                            class="media-item"
                            :data-asset-id="asset.id"
                            :class="{ chosen: selectedId === asset.id }"
                            @click="selectCard(asset, $event)"
                        >
                            <div class="media-item-select">
                                <button
                                    class="icon-button"
                                    :disabled="working"
                                    @click="selectedId = asset.id"
                                    :aria-label="`Preview ${asset.title}`"
                                >
                                    <CuePathGlyph v-if="['video', 'pdf', 'docx', 'slides'].includes(asset.kind)"
                                        :name="asset.kind === 'video' ? 'video' : 'file'"
                                        :variant="selectedId === asset.id ? 'solid' : 'outline'" :size="17" />
                                    <component v-else :is="asset.kind === 'image' ? Image : FileText" :size="17" />
                                </button>
                                <span>
                                    <input
                                        v-if="editingItem === asset.id"
                                        ref="renameInput"
                                        class="media-inline-name"
                                        v-model="itemTitle"
                                        :aria-label="`Rename ${asset.title}`"
                                        maxlength="160"
                                        :disabled="working"
                                        @keydown.enter.prevent="saveItemName"
                                        @keydown.esc.prevent="
                                            editingItem = false
                                        "
                                        @blur="saveItemName"
                                    />
                                    <button
                                        v-else
                                        class="media-item-name"
                                        :disabled="working"
                                        @click="selectedId = asset.id"
                                        @dblclick.prevent="startRename(asset)"
                                        @keydown.f2.prevent="startRename(asset)"
                                        title="Double-click or press F2 to rename"
                                    >
                                        {{ asset.title }}
                                    </button>
                                    <small>{{
                                        asset.kind === "slideshow"
                                            ? `${asset.metadata.image_ids.length} images · Slideshow`
                                            : asset.source === "r2"
                                              ? "Uploaded file"
                                              : asset.source === "native"
                                                ? `${asset.metadata.pages || 0} slides · ${asset.status === "review" ? "Needs review" : asset.status}`
                                                : "Public link"
                                    }}</small>
                                </span>
                            </div>
                            <button v-if="asset.kind === 'video'" type="button" class="icon-button"
                                :class="{ 'video-muted': asset.metadata?.mute_on_take }"
                                :aria-label="`Mute ${asset.title} when sent live`"
                                :aria-pressed="!!asset.metadata?.mute_on_take"
                                :title="asset.metadata?.mute_on_take ? 'Unmute video on next take' : 'Mute video on next take'"
                                :disabled="working || busy || asset.status !== 'ready'"
                                @click.stop="toggleVideoAudio(asset)">
                                <component :is="asset.metadata?.mute_on_take ? VolumeX : Volume2" :size="15" />
                            </button>
                            <details
                                class="media-row-actions"
                                @toggle="
                                    if ($event.target.open)
                                        selectedId = asset.id;
                                "
                            >
                                <summary
                                    :aria-label="`Actions for ${asset.title}`"
                                >
                                    <MoreHorizontal :size="16" />
                                </summary>
                                <div class="media-row-menu">
                                    <label
                                        >Move to group<select
                                            :value="groupKey"
                                            :disabled="working"
                                            @change="moveToGroup"
                                        >
                                            <option
                                                v-for="group in moveChoices"
                                                :key="group.id"
                                                :value="group.id"
                                            >
                                                {{ group.name }}
                                            </option>
                                        </select></label
                                    >
                                    <button
                                        type="button"
                                        class="text-button danger"
                                        :disabled="working || selectedLive"
                                        @click="remove"
                                    >
                                        Delete item
                                    </button>
                                </div>
                            </details>
                            <button
                                class="icon-button"
                                :aria-label="
                                    selectedId === asset.id
                                        ? 'Send background to Live'
                                        : `Send ${asset.title} to Live`
                                "
                                :disabled="
                                    asset.status !== 'ready' || working || busy
                                "
                                @click="sendAsset(asset)"
                            >
                                <Send :size="15" />
                            </button>
                        </div>
                    </div>
                    <form
                        v-if="slideshowDraft"
                        class="media-add-form slideshow-editor"
                        @submit.prevent="saveSlideshow"
                    >
                        <h3>
                            {{
                                slideshowDraft.id
                                    ? "Edit slideshow"
                                    : "Create slideshow"
                            }}
                        </h3>
                        <input
                            ref="slideInput"
                            class="media-file-input"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            multiple
                            @change="chooseSlideUploads"
                        />
                        <button
                            type="button"
                            class="secondary"
                            :disabled="working || !cloudReady"
                            @click="slideInput.click()"
                        >
                            <Upload :size="15" />Upload images
                        </button>
                        <button
                            type="button"
                            class="secondary"
                            :aria-expanded="showImagePicker"
                            :disabled="working"
                            @click="openImagePicker"
                        >
                            <Image :size="15" />Workspace images
                        </button>
                        <p class="field-help">
                            Drag to reorder, or use the arrow buttons. Up to 100
                            images. Changes apply to Live only when sent.
                        </p>
                        <div class="slideshow-thumbnails">
                            <div
                                v-for="(id, index) in slideshowDraft.images"
                                :key="id"
                                class="slide-thumbnail"
                                draggable="true"
                                @dragstart="slideDragging = index"
                                @dragover.prevent
                                @drop.prevent="
                                    if (slideDragging !== null)
                                        moveSlide(
                                            slideDragging,
                                            index - slideDragging,
                                        );
                                    slideDragging = null;
                                "
                                @dragend="slideDragging = null"
                            >
                                <button
                                    type="button"
                                    class="slide-thumbnail-preview"
                                    :aria-label="`Preview slide ${index + 1}`"
                                    @click="
                                        page = index + 1;
                                        pausePreview();
                                    "
                                >
                                    <img
                                        :src="
                                            imageUrl(
                                                assets.find((a) => a.id === id),
                                            )
                                        "
                                        alt=""
                                    /></button
                                ><span
                                    >{{ index + 1 }} ·
                                    {{
                                        assets.find((a) => a.id === id)?.title
                                    }}</span
                                >
                                <div class="button-row">
                                    <button
                                        type="button"
                                        class="icon-button"
                                        :aria-label="`Move slide ${index + 1} earlier`"
                                        :disabled="index === 0 || working"
                                        @click="moveSlide(index, -1)"
                                    >
                                        <SkipBack :size="14" /></button
                                    ><button
                                        type="button"
                                        class="icon-button"
                                        :aria-label="`Move slide ${index + 1} later`"
                                        :disabled="
                                            index ===
                                                slideshowDraft.images.length -
                                                    1 || working
                                        "
                                        @click="moveSlide(index, 1)"
                                    >
                                        <SkipForward :size="14" /></button
                                    ><button
                                        type="button"
                                        class="icon-button danger"
                                        :aria-label="`Remove slide ${index + 1}`"
                                        :disabled="working"
                                        @click="
                                            slideshowDraft.images.splice(
                                                index,
                                                1,
                                            )
                                        "
                                    >
                                        <Trash2 :size="14" />
                                    </button>
                                </div>
                            </div>
                        </div>
                        <details class="slideshow-options">
                            <summary>Slideshow settings</summary>
                            <label
                                >Playback mode<select
                                    aria-label="Playback mode"
                                    v-model="slideshowDraft.automatic"
                                >
                                    <option :value="true">Automatic</option>
                                    <option :value="false">
                                        Manual advance
                                    </option>
                                </select></label
                            >
                            <label
                                >Seconds per image<input
                                    v-model.number="slideshowDraft.interval"
                                    type="number"
                                    min="2"
                                    max="300"
                                    required
                            /></label>
                            <label
                                >Transition<select
                                    aria-label="Transition"
                                    v-model="slideshowDraft.transition"
                                >
                                    <option value="cut">Cut</option>
                                    <option value="fade">Fade</option>
                                    <option value="zoom-dissolve">
                                        Zoom Dissolve
                                    </option>
                                    <option value="push">Push</option>
                                </select></label
                            >
                            <label class="media-checkbox"
                                ><input
                                    type="checkbox"
                                    v-model="slideshowDraft.loop"
                                />Loop slideshow</label
                            >
                        </details>
                        <p v-if="transitionNeedsSave" class="field-help">
                            Save the transition before sending this slideshow live.
                        </p>
                        <div class="button-row">
                            <button
                                class="primary"
                                :disabled="
                                    working || !slideshowDraft.images.length
                                "
                            >
                                Save slideshow</button
                            ><button
                                type="button"
                                class="text-button"
                                :disabled="working"
                                @click="cancelSlideshowEdit"
                            >
                                Cancel
                            </button>
                        </div>
                    </form>
                    <form
                        v-if="
                            addingItem && (kind !== 'file' || fileFlow === 'link') &&
                            !slideshowDraft &&
                            groupKind !== 'slideshow'
                        "
                        class="media-add-form"
                        @submit.prevent="addLink"
                    >
                        <h3>
                            Add
                            {{
                                groupKind === "file"
                                    ? "a public link"
                                    : groupKind === "image"
                                      ? "an image"
                                      : "a video"
                            }}
                        </h3>
                        <div v-if="kind !== 'file'" class="media-library-actions">
                            <button
                                type="button"
                                class="new-item"
                                :disabled="working || !cloudReady"
                                @click="fileInput.click()"
                            >
                                <Upload :size="16" />Upload file
                            </button>

                        </div>

                        <label
                            >Item name<input
                                v-model="title"
                                maxlength="160"
                                placeholder="e.g. Sunday welcome"
                                required /></label
                        ><label v-if="groupKind === 'file'"
                            >Type<select v-model="linkKind">
                                <template v-if="kind === 'file'"
                                    ><option value="pdf">PDF link</option>
                                    <option value="slides">
                                        Published Google Slides embed
                                    </option></template
                                ><template v-else
                                    ><option value="video">
                                        Video / YouTube / HLS stream
                                    </option>
                                    <option value="image">
                                        Image link
                                    </option></template
                                >
                            </select></label
                        ><label
                            >Public link<input
                                v-model="link"
                                type="url"
                                placeholder="https://…"
                                required
                        /></label>
                        <p class="field-help">
                            {{
                                kind === "file"
                                    ? "PDF links need cross-origin access. Google Slides must be published to web; use PDF for page thumbnails and slide-by-slide control."
                                    : groupKind === "image"
                                      ? "Use a public HTTPS image link. The source must allow image display and cross-origin access."
                                      : "Use an embeddable YouTube video, browser-compatible MP4/WebM file or HLS stream. The source must allow playback and cross-origin access."
                            }}
                        </p>
                        <button
                            class="secondary"
                            :disabled="working || !title.trim() || !link.trim()"
                        >
                            <Plus :size="15" />Add to group
                        </button>
                        <button
                            type="button"
                            class="text-button"
                            @click="addingItem = false"
                        >
                            Cancel
                        </button>
                    </form>
                </div>
                <section
                    v-if="
                        selected &&
                        !['image', 'video'].includes(selected.kind) &&
                        !slideshowDraft
                    "
                    class="media-playback-panel"
                    aria-label="Selected media controls"
                >
                    <h3>{{ selected.title }}</h3>
                    <p v-if="selected.status === 'deleting'" class="field-help">
                        Deletion is incomplete. Retry deleting this item or its
                        group.
                    </p>
                    <button
                        v-if="
                            selected.kind === 'presentation' &&
                            selected.status === 'ready'
                        "
                        class="secondary"
                        @click="wordEditor = true"
                    >
                        <Pencil :size="16" />Edit presentation
                    </button>
                    <details class="media-item-management">
                        <summary>Manage item</summary>
                        <label
                            >Move to group<select
                                :value="groupKey"
                                aria-label="Move to group"
                                @change="moveToGroup"
                            >
                                <option
                                    v-for="group in moveChoices"
                                    :key="group.id"
                                    :value="group.id"
                                >
                                    {{ group.name }}
                                </option>
                            </select></label
                        >
                        <button
                            class="text-button"
                            :disabled="working || selectedLive"
                            @click="remove"
                        >
                            Delete item
                        </button>
                    </details>
                    <p
                        v-if="selected.status === 'uploading'"
                        class="field-help"
                    >
                        This upload has not finished. Retry it before sending to
                        Live.
                    </p>
                    <template v-if="selected.kind === 'video'"
                        ><div class="field-row">
                            <h3>Preview playback</h3>
                        </div>
                        <label class="media-checkbox"
                            ><input type="checkbox" v-model="loop" />Loop when
                            sent live</label
                        ><label class="media-checkbox"
                            ><input type="checkbox" :checked="!!selected.metadata?.mute_on_take" :disabled="working || busy" @change="toggleVideoAudio(selected)" />Mute when
                            sent live</label
                        ></template
                    >
                    <template
                        v-if="
                            ['pdf', 'docx', 'presentation'].includes(
                                selected.kind,
                            )
                        "
                        ><div class="field-row">
                            <h3>Document pages</h3>
                            <span>{{ page }} / {{ pages }}</span>
                        </div>
                        <div class="field-row" role="group" aria-label="Presenter control">
                            <span>Presenter control</span>
                            <div class="button-row">
                                <button v-for="mode in ['off','preview','live']" :key="mode" type="button" class="secondary"
                                    :aria-pressed="presenterMode === mode" :disabled="mode === 'live' && !selectedLive"
                                    @click="presenterMode = mode">{{ {off:'Off', preview:'Preview', live:'Live'}[mode] }}</button>
                            </div>
                        </div>
                        <label
                            >Go to page<input
                                v-model.number="page"
                                type="number"
                                min="1"
                                :max="pages"
                        /></label>
                        <div class="media-pages">
                            <button
                                v-for="number in pageNumbers"
                                :key="selected.id + ':' + number"
                                :class="{
                                    chosen: page === number,
                                    'on-air':
                                        selectedLive &&
                                        (liveBackground.page || 1) === number,
                                }"
                                :aria-current="
                                    page === number ? 'page' : undefined
                                "
                                :aria-label="`Preview page ${number}`"
                                @click="page = number"
                            >
                                <NativePresentation
                                    v-if="selected.kind === 'presentation'"
                                    :metadata="selected.metadata"
                                    :page="number"
                                />
                                <DocumentPage
                                    v-else-if="selected.kind === 'docx'"
                                    :metadata="selected.metadata"
                                    :page="number"
                                />
                                <PdfPage
                                    v-else
                                    :url="sourceUrl"
                                    :page="number"
                                    thumbnail
                                    @loaded="pages = $event.pages"
                                />
                                <span class="media-page-caption"
                                    ><span>{{ number }}</span
                                    ><span
                                        v-if="page === number"
                                        class="media-page-state"
                                        >Preview</span
                                    ><span
                                        v-if="
                                            selectedLive &&
                                            (liveBackground.page || 1) ===
                                                number
                                        "
                                        class="media-page-live"
                                        >Live</span
                                    ></span
                                >
                            </button>
                        </div>
                        <div class="field-row">
                            <button
                                class="text-button"
                                :disabled="pageWindow === 0"
                                @click="
                                    pageWindow = Math.max(0, pageWindow - 12)
                                "
                            >
                                Previous pages</button
                            ><button
                                class="text-button"
                                :disabled="pageWindow + 12 >= pages"
                                @click="pageWindow += 12"
                            >
                                More pages
                            </button>
                        </div></template
                    >
                    <template v-if="selected.kind === 'docx'">
                        <label
                            >Presentation text size<select
                                :value="selected.metadata.font_size"
                                :disabled="working"
                                @change="resizeDocument"
                            >
                                <option
                                    v-for="size in [32, 40, 52, 64, 76, 88]"
                                    :value="size"
                                    :key="size"
                                >
                                    {{ size }} px
                                </option>
                            </select></label
                        >
                        <p class="field-help">
                            Landscape text pages. Larger text creates more
                            pages. Images and original Word formatting are not
                            included. Live changes only when you send it again.
                        </p>
                    </template>
                    <p v-if="selected.kind === 'slides'" class="field-help">
                        Published Google Slides is shown as an embedded
                        presentation. For operator-controlled page selection and
                        thumbnails, export it as PDF and add that file.
                    </p>
                    <p class="field-help">
                        The preview does not change Live. Send this background
                        live, then choose text in another section. Use the
                        Transparent checkbox above Preview to show media
                        underneath.
                    </p>
                    <template v-if="selectedLive"
                        ><div class="editor-divider"></div>
                        <h3>Live playback</h3>
                        <div
                            v-if="selected.kind === 'video'"
                            class="media-live-actions"
                        >
                            <label
                                >Live volume<input
                                    type="range"
                                    min="0"
                                    max="1"
                                    step="0.05"
                                    :value="liveBackground.volume"
                                    @change="
                                        control('settings', {
                                            volume: Number($event.target.value),
                                        })
                                    " /></label
                            ><button
                                class="text-button"
                                @click="
                                    control('settings', {
                                        muted: !liveBackground.muted,
                                    })
                                "
                            >
                                {{
                                    liveBackground.muted
                                        ? "Unmute live"
                                        : "Mute live"
                                }}
                            </button>
                        </div>
                        <div
                            v-if="selected.kind === 'slideshow'"
                            class="media-live-actions"
                        >
                            <span
                                >Slide {{ liveSlide }} /
                                {{
                                    liveBackground.metadata.slides.length
                                }}</span
                            >
                            <button
                                class="secondary"
                                :disabled="
                                    working ||
                                    (!liveBackground.loop && liveSlide <= 1)
                                "
                                @click="
                                    control('page', {
                                        direction: 'reverse',
                                        page:
                                            liveSlide > 1
                                                ? liveSlide - 1
                                                : liveBackground.metadata.slides
                                                      .length,
                                    })
                                "
                            >
                                <SkipBack :size="14" />Previous slide
                            </button>
                            <button
                                class="secondary"
                                :disabled="working"
                                @click="control(livePlaying ? 'pause' : 'play')"
                            >
                                <component
                                    :is="livePlaying ? Pause : Play"
                                    :size="14"
                                />{{
                                    livePlaying
                                        ? "Pause slideshow"
                                        : "Play slideshow"
                                }}
                            </button>
                            <button
                                class="secondary"
                                :disabled="
                                    working ||
                                    (!liveBackground.loop &&
                                        liveSlide >=
                                            liveBackground.metadata.slides
                                                .length)
                                "
                                @click="
                                    control('page', {
                                        direction: 'forward',
                                        page:
                                            liveSlide <
                                            liveBackground.metadata.slides
                                                .length
                                                ? liveSlide + 1
                                                : 1,
                                    })
                                "
                            >
                                Next slide<SkipForward :size="14" />
                            </button>
                        </div>
                        <div
                            v-if="
                                ['pdf', 'docx', 'presentation'].includes(
                                    selected.kind,
                                )
                            "
                            class="field-row"
                        >
                            <button
                                class="secondary"
                                :disabled="liveBackground.page <= 1 || working"
                                @click="
                                    control('page', {
                                        page: liveBackground.page - 1,
                                    })
                                "
                            >
                                <SkipBack :size="14" />Previous live</button
                            ><button
                                class="secondary"
                                :disabled="
                                    liveBackground.page >= pages || working
                                "
                                @click="
                                    control('page', {
                                        page: liveBackground.page + 1,
                                    })
                                "
                            >
                                Next live<SkipForward :size="14" />
                            </button>
                        </div>
                        <button
                            class="secondary"
                            :disabled="working"
                            @click="stop"
                        >
                            <Square :size="14" />Stop background
                        </button></template
                    >
                </section>
                <p v-if="!selected && !slideshowDraft && !addingItem" class="field-help">
                    Select an item in the library to preview and prepare it.
                </p>
            </div>
            </div>
            <footer
                v-if="
                    groupDraft ||
                    renaming ||
                    notice ||
                    groupName !== savedGroupName
                "
                class="editor-footer"
            >
                <button
                    class="secondary"
                    :disabled="
                        working ||
                        !groupName.trim() ||
                        (!groupDraft && !activeGroup)
                    "
                    @click="saveGroup"
                >
                    <Save :size="15" />Save group
                </button>
                <button
                    v-if="!groupDraft && renaming"
                    type="button"
                    class="secondary"
                    :disabled="working"
                    @click="cancelGroupEdit"
                >
                    Cancel
                </button>
                <span
                    v-if="notice"
                    class="inline-status"
                    role="status"
                    :title="notice"
                    >{{ notice }}</span
                >
                <button
                    v-if="activeGroup"
                    class="icon-button danger"
                    aria-label="Delete group"
                    :disabled="working"
                    @click="removeGroup"
                >
                    <Trash2 :size="17" />
                </button>
            </footer>
        </section>
        <dialog
            ref="imagePickerDialog"
            class="workspace-image-modal"
            aria-labelledby="workspace-image-picker-title"
            @cancel.prevent="showImagePicker = false"
            @close="showImagePicker = false"
            @click="closePickerOnBackdrop"
        >
            <section
                v-if="slideshowDraft"
                class="workspace-image-picker"
                aria-labelledby="workspace-image-picker-title"
            >
                <div class="field-row">
                    <h3 id="workspace-image-picker-title">Workspace images</h3>
                    <button
                        type="button"
                        class="text-button"
                        @click="showImagePicker = false"
                    >
                        Done
                    </button>
                </div>
                <input
                    ref="imagePickerSearch"
                    v-model="imagePickerQuery"
                    aria-label="Search workspace images"
                    placeholder="Search images…"
                />
                <div class="workspace-image-grid">
                    <button
                        v-for="image in pickerImages"
                        :key="image.id"
                        type="button"
                        class="workspace-image-option"
                        :class="{
                            added: slideshowDraft.images.includes(image.id),
                        }"
                        :disabled="
                            working ||
                            slideshowDraft.images.includes(image.id) ||
                            slideshowDraft.images.length >= 100
                        "
                        :aria-label="
                            slideshowDraft.images.includes(image.id)
                                ? `${image.title} already added`
                                : `Add ${image.title}`
                        "
                        @click="addWorkspaceImage(image)"
                    >
                        <img
                            :src="imageUrl(image)"
                            alt=""
                            loading="lazy"
                        /><span>{{ image.title }}</span
                        ><small>{{
                            slideshowDraft.images.includes(image.id)
                                ? "Added"
                                : "Add image"
                        }}</small>
                    </button>
                </div>
                <p v-if="!availableImages.length" class="field-help">
                    No saved images in this workspace. Upload images above.
                </p>
                <p
                    v-if="
                        availableImages.length && !filteredPickerImages.length
                    "
                    class="field-help"
                >
                    No images match this search.
                </p>
                <nav
                    class="workspace-image-pagination"
                    aria-label="Workspace image pages"
                >
                    <button
                        type="button"
                        class="secondary"
                        :disabled="imagePickerPage <= 1"
                        @click="imagePickerPage--"
                    >
                        Previous
                    </button>
                    <span role="status"
                        >Page {{ imagePickerPage }} of {{ pickerPageCount }} ·
                        {{ filteredPickerImages.length }} images</span
                    >
                    <button
                        type="button"
                        class="secondary"
                        :disabled="imagePickerPage >= pickerPageCount"
                        @click="imagePickerPage++"
                    >
                        Next
                    </button>
                </nav>
            </section>
        </dialog>
    </div>
</template>
<style scoped>
.video-muted { background: var(--ui-selected); }

.editor > .panel-heading > div { min-width: 0; overflow-wrap: anywhere; }

.media-group-toolbar {
    flex: none;
    padding: 16px 18px 0;
}
.media-group-toolbar label {
    margin: 0;
}
.media-items {
    display: grid;
    gap: 8px;
    margin: 14px 0;
}
.media-item {
    cursor: pointer;
    display: flex;
    align-items: center;
    border: 1px solid #e0e4d8;
    border-radius: 5px;
    min-width: 0;
    padding: 8px;
    gap: 3px;
}
.media-item.chosen {
    background: #eff2e7;
    border-color: #a9b790;
}
.media-item-select {
    min-width: 0;
    flex: 1;
    display: flex;
    align-items: center;
    text-align: left;
    gap: 8px;
    padding: 5px 0;
}
.media-item-select > span {
    min-width: 0;
}
.media-item-select strong {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 12px;
}
.media-item-select small {
    color: #7d8773;
    font-size: 10px;
}
.file-choices {display:grid;gap:8px;padding:12px;}
.file-choices button:not(.text-button) {display:flex;align-items:center;gap:12px;padding:10px 12px;text-align:start;color:var(--ui-ink);background:var(--ui-surface);border:1px solid var(--ui-border);border-radius:6px;}
.file-choices button[aria-pressed="true"] {background:var(--ui-selected);}
.file-choices svg {flex:none;}
.file-choices small {display:block;color:var(--ui-muted);margin-top:3px;line-height:1.4;}
.file-choices .text-button {justify-self:start;}
.file-upload-flow {padding:0 12px 12px;}
.media-add-form {
    background: #fafaf6;
    border: 1px solid #e4e5dc;
    border-radius: 6px;
    padding: 14px;
    margin-top: 16px;
}
.media-add-form h3 {
    margin-bottom: 14px;
}
.media-add-form .media-library-actions {
    padding: 0;
    margin-bottom: 12px;
}
.media-add-form .text-button {
    margin-left: 10px;
}
.media-workspace {
    grid-column: 1 / span 2;
    display: grid;
    grid-template-columns: clamp(190px, 17vw, 240px) minmax(0, 1fr);
    gap: 18px;
    height: 100%;
    min-height: 0;
}
.library,
.editor {
    display: flex;
    flex-direction: column;
    min-height: 0;
    height: 100%;
}
.panel-heading h2 {
    overflow-wrap: anywhere;
    max-width: 100%;
    font-size: 16px;
}
.media-library-actions {
    padding: 0 14px;
}
.media-library-actions .new-item {
    width: 100%;
    margin: 0 0 8px;
}
.media-local {
    width: 100%;
    font-size: 10px;
    padding: 8px;
}
.media-file-input {
    display: none;
}
.library-search {
    margin: 14px;
    display: flex;
    align-items: center;
    gap: 7px;
    border: 1px solid #dedfd7;
    border-radius: 5px;
    padding: 0 9px;
    min-width: 0;
}
.library-search input {
    width: 100%;
    min-width: 0;
    padding: 9px 0;
    border: 0;
    background: transparent;
    font-size: 11px;
}
.item-description {
    min-width: 0;
    flex: 1;
}
.item-description strong {
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}
.library-items {
    min-height: 0;
    overflow-y: auto;
    flex: 1;
}
.media-help {
    padding: 12px;
    font-size: 11px;
    line-height: 1.7;
    color: #8b9481;
}
.media-tabs {
    margin: 12px 18px 0;
    flex: none;
}
.media-tabs button {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
}
.editor-scroll {
    min-height: 0;
}
.media-notice {
    padding: 12px;
    background: #f4f5ed;
    border: 1px solid #e0e6d5;
    border-radius: 5px;
    font-size: 11px;
    line-height: 1.7;
    margin-bottom: 15px;
}
.media-notice.error {
    background: #fff0eb;
    color: #a35f4a;
}
.media-notice button {
    margin-top: 8px;
}
.media-upload {
    display: flex;
    flex-direction: column;
    gap: 8px;
    font-size: 11px;
    margin-bottom: 18px;
}
.media-upload progress {
    width: 100%;
}
.media-pages {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
}
.media-pages > button {
    border: 2px solid var(--ui-border);
    border-radius: 6px;
    padding: 5px;
    background: var(--ui-control);
    color: var(--ui-ink);
    min-width: 0;
}
.media-pages > button.chosen {
    border-color: var(--ui-focus, var(--cuepath-periwinkle));
    background: var(--ui-selected);
    box-shadow: 0 0 0 1px var(--ui-focus, var(--cuepath-periwinkle));
}
.media-pages > button:focus-visible {
    outline: 3px solid var(--ui-focus, var(--cuepath-periwinkle));
    outline-offset: 2px;
}
.media-pages .pdf-page,
.media-pages .document-page {
    height: 90px;
    pointer-events: none;
}
.media-pages .native-presentation {
    aspect-ratio: 16 / 9;
    height: auto;
    pointer-events: none;
}
.media-page-caption {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: 6px;
    font-size: 11px;
}
.media-page-state {
    margin-left: auto;
    font-weight: 700;
}
.media-page-live {
    margin-left: auto;
    padding: 2px 6px;
    border-radius: 3px;
    background: var(--ui-live-bg);
    color: var(--ui-live-ink);
    font-weight: 700;
}
.media-checkbox {
    display: flex;
    align-items: center;
    gap: 8px;
}
.media-checkbox input {
    width: 14px !important;
    flex: 0 0 14px;
    margin: 0 !important;
}
.media-live-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin: 15px 0;
}
.media-live-actions label {
    width: 100%;
    margin: 0;
}
.editor-footer {
    flex: none;
}
.library-note {
    margin-top: auto;
    flex: none;
}
@media (max-width: 960px) {
    .media-workspace {
        grid-column: 1/-1;
        height: auto;
        min-height: 500px;
    }
    .library,
    .editor {
        height: auto;
        max-height: 850px;
    }
}
@media (max-width: 620px) {
    .media-workspace {
        grid-template-columns: 1fr;
    }
    .library {
        max-height: 360px;
    }
    .editor {
        min-height: 450px;
    }
    .media-pages {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}
</style>

<style scoped>
.library-search {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px;
    border: 1px solid #e3e4dc;
    border-radius: 5px;
    color: #92998a;
}
.library-search > svg {
    flex: none;
}
.library-search input {
    width: 100%;
    min-width: 0;
    border: 0;
    background: transparent;
    padding: 0;
    outline: none;
    font-size: 10px;
}
.library-item .item-description strong {
    text-overflow: ellipsis;
    overflow: hidden;
    white-space: nowrap;
}
.media-live-actions > span {
    font-size: 11px;
    color: #8b9480;
}
</style>

<style scoped>
.media-overlay-option {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 12px 0;
}
.media-overlay-option input {
    flex: 0 0 14px;
    width: 14px;
    margin: 0;
}
</style>

<style scoped>
.slideshow-thumbnails {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
}
.slide-thumbnail {
    border: 1px solid #deded4;
    padding: 6px;
    border-radius: 6px;
    min-width: 0;
    cursor: grab;
}
.slide-thumbnail img {
    width: 100%;
    height: 90px;
    object-fit: contain;
    background: #172239;
}
.slide-thumbnail span {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 11px;
}
.slideshow-editor {
    margin-top: 14px;
}
</style>

<style scoped>
.media-create-menu {
    position: relative;
}
.media-group-types {
    position: absolute;
    top: calc(100% - 8px);
    left: 14px;
    right: 14px;
    z-index: 20;
    padding: 5px;
    background: var(--ui-surface, var(--cuepath-white, white));
    color: var(--ui-ink, var(--cuepath-navy, #0f2b6a));
    border: 1px solid var(--ui-border, var(--cuepath-periwinkle, #8791c7));
    border-radius: 7px;
    box-shadow: var(--ui-shadow, 0 8px 20px #17223918);
}
.media-group-types button {
    color: inherit;
    width: 100%;
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 12px;
    text-align: left;
    border-radius: 4px;
}
.media-group-types button:hover,
.media-group-types button:focus-visible {
    background: var(--ui-selected, var(--cuepath-surface-soft, #f1f2f9));
}
.media-group-type {
    margin: 0 0 6px;
    color: #76836c;
    font-size: 11px;
    font-weight: 600;
}
</style>

<style scoped>
[aria-label="Presenter control"] button[aria-pressed="true"] { outline: 2px solid currentColor; }
</style>
