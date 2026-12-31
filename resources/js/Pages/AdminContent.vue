<script setup>
import { computed, ref, watch } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import LandingSectionEditor from "../Components/LandingSectionEditor.vue";
import AuthImageEditor from "../Components/AuthImageEditor.vue";
import AdminShell from "../Components/AdminShell.vue";
import ArticleBlockEditor from "../Components/ArticleBlockEditor.vue";
const props = defineProps({
    navigation: Array,
    staffRole: String,
    urls: Object,
    kind: String,
    mode: String,
    records: Object,
    search: String,
    entry: Object,
    draft: Object,
    revisions: Object,
    status: String,
    listUrl: String,
    createUrl: String,
    saveUrl: String,
    publicationUrl: String,
    previewUrl: String,
    canPublish: Boolean,
    editorialTimezone: String,
    uploadUrl: String,
    uploadedAsset: Object,
    coverPreviewUrl: String,
    socialPreviewUrl: String,
    draftBodyHtml: String,
    campaignCreateUrl: String,
    bodyImagePreviews: Object,
    landingImagePreviews: Object,
    embedHosts: Array,
    authImageSlots: Object,
    authImagePreviews: Object,
});
const title = computed(
    () => ({ page: "Pages & SEO", faq: "FAQs", post: "Blog" })[props.kind],
);
const section = computed(
    () =>
        `content.${{ page: "pages", faq: "faqs", post: "posts" }[props.kind]}`,
);
const searchForm = useForm({ search: props.search || "" });
const isPrivacyPage = computed(
    () => props.kind === "page" && props.draft?.slug === "privacy-policy",
);
const initial = () => ({
    kind: props.kind,
    version: props.entry?.version || null,
    ...props.draft,
    ...(props.kind === "post" || isPrivacyPage.value
        ? { body_format: "blocks", body_blocks: props.draft?.body_blocks || [] }
        : {}),
});
const form = useForm(initial());
const isAuthPresentation = computed(
    () => props.kind === "page" && form.slug === "auth-presentation",
);
const publication = useForm({
    version: props.entry?.version,
    action: "publish",
    publish_at: "",
});
const restoreForm = useForm({ version: props.entry?.version });
const upload = useForm({
    image: null,
    slot: "cover",
    block_id: null,
    landing_key: null,
    auth_key: null,
});
const authPreviews = ref({ ...props.authImagePreviews });
const landingPreviews = ref({ ...props.landingImagePreviews });
const bodyPreviews = ref({ ...props.bodyImagePreviews });
const coverUrl = ref(props.coverPreviewUrl);
const socialUrl = ref(props.socialPreviewUrl);
const slugEdited = ref(Boolean(props.entry));
watch(
    () => [props.entry?.id, props.entry?.version, props.kind, props.mode],
    () => {
        form.defaults(initial());
        form.reset();
        form.clearErrors();
        publication.version = props.entry?.version;
        restoreForm.version = props.entry?.version;
        publication.clearErrors();
        coverUrl.value = props.coverPreviewUrl;
        socialUrl.value = props.socialPreviewUrl;
        slugEdited.value = Boolean(props.entry);
        bodyPreviews.value = { ...props.bodyImagePreviews };
        landingPreviews.value = { ...props.landingImagePreviews };
        authPreviews.value = { ...props.authImagePreviews };
    },
);
watch(
    () => form.title,
    (value) => {
        if (props.kind === "post" && !slugEdited.value && !props.entry)
            form.slug = value
                .toLowerCase()
                .normalize("NFKD")
                .replace(/[^a-z0-9]+/g, "-")
                .replace(/^-|-$/g, "")
                .slice(0, 160);
    },
);
watch(
    () => props.uploadedAsset,
    (asset) => {
        if (!asset) return;
        if (asset.slot === "auth") {
            form.auth_images[asset.auth_key].asset_id = asset.id;
            authPreviews.value[asset.auth_key] = { url: asset.url };
        } else if (asset.slot === "landing") {
            form.landing_images[asset.landing_key].asset_id = asset.id;
            landingPreviews.value[asset.landing_key] = asset.url;
        } else if (asset.slot === "cover") {
            form.cover_image_id = asset.id;
            coverUrl.value = asset.url;
        } else if (asset.slot === "body") {
            bodyPreviews.value[asset.id] = asset.url;
            form.body_blocks = form.body_blocks.map((block) =>
                block.id === asset.block_id
                    ? { ...block, asset_id: asset.id }
                    : block,
            );
        } else {
            form.social_image_id = asset.id;
            socialUrl.value = asset.url;
        }
    },
);
function uploadAuthImage(image, key) {
    upload.image = image;
    upload.slot = "auth";
    upload.auth_key = key;
    upload.landing_key = null;
    upload.block_id = null;
    upload.post(props.uploadUrl, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => upload.reset("image", "auth_key"),
    });
}
function uploadLandingImage(image, key) {
    upload.auth_key = null;
    upload.image = image;
    upload.slot = "landing";
    upload.landing_key = key;
    upload.block_id = null;
    upload.post(props.uploadUrl, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => upload.reset("image", "landing_key"),
    });
}
function uploadBodyImage(image, blockId) {
    upload.auth_key = null;
    upload.landing_key = null;
    upload.image = image;
    upload.slot = "body";
    upload.block_id = blockId;
    upload.post(props.uploadUrl, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => upload.reset("image", "block_id"),
    });
}
function save() {
    if (props.entry) form.put(props.saveUrl, { preserveScroll: true });
    else form.post(props.saveUrl);
}
function publish(action) {
    publication.action = action;
    publication.post(props.publicationUrl, { preserveScroll: true });
}
function uploadImage(event, slot) {
    upload.auth_key = null;
    upload.landing_key = null;
    const image = event.target.files[0];
    if (!image) return;
    upload.image = image;
    upload.slot = slot;
    upload.block_id = null;
    upload.post(props.uploadUrl, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => upload.reset("image"),
    });
    event.target.value = "";
}
function removeImage(slot) {
    if (slot === "cover") {
        form.cover_image_id = null;
        form.cover_image_alt = "";
        coverUrl.value = null;
    } else {
        form.social_image_id = null;
        form.social_image_alt = "";
        socialUrl.value = null;
    }
}
const date = (value) =>
    value
        ? new Date(
              value.includes("T") ? value : value.replace(" ", "T") + "Z",
          ).toLocaleString("en-NG", {
              dateStyle: "medium",
              timeStyle: "short",
              timeZone: props.editorialTimezone,
          })
        : "—";
</script>

<template>
    <AdminShell
        :navigation="navigation"
        :staff-role="staffRole"
        :urls="urls"
        :section="section"
        :title="title"
        :badge="canPublish ? 'Editor & publisher' : 'Draft editing'"
    >
        <p v-if="status" class="notice" role="status">{{ status }}</p>
        <template v-if="mode === 'list'">
            <div class="list-toolbar">
                <p class="intro">
                    {{
                        kind === "page"
                            ? "Manage search metadata and page introductions while preserving the public layouts."
                            : kind === "faq"
                              ? "Create answers, choose their pages and set their display order."
                              : "Write, preview and publish articles for the public blog."
                    }}
                </p>
                <Link v-if="createUrl" class="button" :href="createUrl">{{
                    kind === "faq" ? "Create FAQ" : "Create article"
                }}</Link>
            </div>
            <form class="search" @submit.prevent="searchForm.get(listUrl)">
                <label for="content-search"
                    >Search {{ title.toLowerCase() }}</label
                >
                <div>
                    <input
                        id="content-search"
                        v-model="searchForm.search"
                        type="search"
                        maxlength="100"
                        placeholder="Search by title"
                    /><button :disabled="searchForm.processing">Search</button
                    ><Link v-if="search" :href="listUrl">Clear</Link>
                </div>
            </form>
            <div class="table-wrap" tabindex="0" :aria-label="`${title} table`">
                <table>
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Publication</th>
                            <th>Schedule</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="record in records.data" :key="record.id">
                            <td>
                                <Link :href="record.edit_url"
                                    ><strong>{{ record.title }}</strong></Link
                                ><small>{{ record.slug }}</small>
                            </td>
                            <td>
                                <span class="content-status">{{
                                    record.status
                                }}</span><small
                                    v-if="record.unpublished_changes"
                                    >Unpublished changes</small
                                >
                            </td>
                            <td>{{ date(record.scheduled_at) }}</td>
                            <td><Link :href="record.edit_url">Edit →</Link></td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="!records.data.length" class="empty">
                    No content yet. Create your first
                    {{ kind === "faq" ? "FAQ" : "article" }}.
                </p>
            </div>
            <nav class="pagination" aria-label="Content pagination">
                <span
                    >{{ records.total }} records · page
                    {{ records.current_page }} of {{ records.last_page }}</span
                >
                <div>
                    <Link
                        v-if="records.prev_page_url"
                        :href="records.prev_page_url"
                        >Previous</Link
                    ><Link
                        v-if="records.next_page_url"
                        :href="records.next_page_url"
                        >Next</Link
                    >
                </div>
            </nav>
        </template>
        <template v-else>
            <div class="editor-toolbar">
                <Link v-if="campaignCreateUrl" :href="campaignCreateUrl"
                    >Create email campaign →</Link
                >
                <Link :href="listUrl">← Back to {{ title.toLowerCase() }}</Link
                ><a
                    v-if="previewUrl && !form.isDirty"
                    :href="previewUrl"
                    target="_blank"
                    rel="noopener"
                    >Preview saved draft ↗</a
                ><span v-else-if="previewUrl">Save changes to preview</span>
            </div>
            <div class="editor-grid">
                <form
                    id="content-editor"
                    class="editor-main"
                    @submit.prevent="save"
                >
                    <section class="cms-panel">
                        <h2>
                            {{
                                kind === "faq"
                                    ? "Question & answer"
                                    : kind === "page"
                                      ? "Page content"
                                      : "Article"
                            }}
                        </h2>
                        <label for="content-title">{{
                            kind === "faq" ? "Question" : "Title"
                        }}</label><input
                            id="content-title"
                            v-model="form.title"
                            maxlength="200"
                            required
                        />
                        <p v-if="form.errors.title" class="error" role="alert">
                            {{ form.errors.title }}
                        </p>
                        <template v-if="kind !== 'faq'"
                            ><label for="content-slug">{{
                                kind === "page" ? "Page key" : "URL slug"
                            }}</label
                            ><input
                                id="content-slug"
                                v-model="form.slug"
                                :readonly="kind === 'page'"
                                maxlength="160"
                                required
                                @input="slugEdited = true"
                            />
                            <p class="help">
                                {{
                                    kind === "page"
                                        ? "Page keys preserve existing public routes."
                                        : "Changing a published slug creates a redirect when you publish the new version."
                                }}
                            </p>
                            <p
                                v-if="form.errors.slug"
                                class="error"
                                role="alert"
                            >
                                {{ form.errors.slug }}
                            </p></template
                        >
                        <template v-if="kind === 'faq'"
                            ><label for="faq-answer">Answer</label
                            ><textarea
                                id="faq-answer"
                                v-model="form.answer"
                                rows="8"
                                maxlength="10000"
                                required
                            ></textarea>
                            <p class="help">
                                Plain text. Line breaks are preserved.
                            </p>
                            <p
                                v-if="form.errors.answer"
                                class="error"
                                role="alert"
                            >
                                {{ form.errors.answer }}
                            </p>
                            <fieldset>
                                <legend>Show on these pages</legend>
                                <label
                                    v-for="page in [
                                        'home',
                                        'features',
                                        'pricing',
                                        'blog',
                                    ]"
                                    :key="page"
                                    class="checkbox"
                                    ><input
                                        v-model="form.placements"
                                        type="checkbox"
                                        :value="page"
                                    />{{ page }}</label
                                >
                            </fieldset>
                            <label for="faq-order">Display order</label
                            ><input
                                id="faq-order"
                                v-model="form.sort_order"
                                type="number"
                                min="0"
                                max="100000"
                                required
                            />
                            <p class="help">
                                Lower numbers appear first. Save and publish to
                                apply the new order.
                            </p></template
                        >
                        <template v-if="kind === 'post'"
                            ><label for="post-author">Author</label
                            ><input
                                id="post-author"
                                v-model="form.author"
                                maxlength="120"
                                required
                            /><label for="post-excerpt">Excerpt</label
                            ><textarea
                                id="post-excerpt"
                                v-model="form.excerpt"
                                maxlength="1000"
                                rows="3"
                                required
                            ></textarea>
                        </template>
                        <template v-if="kind === 'post' || isPrivacyPage">
                            <h3 class="body-label">{{ isPrivacyPage ? "Policy text" : "Article body" }}</h3>
                            <ArticleBlockEditor
                                :key="`${entry?.id || 'new'}-${entry?.version || 0}`"
                                v-model="form.body_blocks"
                                :legacy-html="draftBodyHtml"
                                :image-previews="bodyPreviews"
                                :uploading="upload.processing"
                                :embed-hosts="embedHosts"
                                @upload="uploadBodyImage"
                            />
                            <p
                                v-if="form.errors.body"
                                class="error"
                                role="alert"
                            >
                                {{ form.errors.body }}
                            </p></template
                        >
                        <template v-if="kind === 'page' && !isAuthPresentation && !isPrivacyPage"
                            ><label for="hero-title"
                                >Page introduction heading</label
                            ><textarea
                                id="hero-title"
                                v-model="form.hero_title"
                                rows="2"
                                maxlength="200"
                                required
                            ></textarea
                            ><label for="hero-description"
                                >Page introduction text</label
                            ><textarea
                                id="hero-description"
                                v-model="form.hero_description"
                                rows="4"
                                maxlength="1000"
                                required
                            ></textarea>
                            <p class="help">
                                Home and Features use this in the hero. Blog
                                uses it in its introduction; Pricing keeps its
                                plan layout.
                            </p></template
                        >
                    </section>
                    <AuthImageEditor
                        v-if="isAuthPresentation"
                        v-model="form.auth_images"
                        :slots="authImageSlots"
                        :previews="authPreviews"
                        :errors="form.errors"
                        :uploading="upload.processing"
                        @upload="uploadAuthImage"
                    />
                    <p
                        v-if="upload.errors.auth_key || upload.errors.image"
                        class="error"
                        role="alert"
                    >
                        {{ upload.errors.auth_key || upload.errors.image }}
                    </p>
                    <LandingSectionEditor
                        v-if="kind === 'page' && form.slug === 'home'"
                        v-model:copy="form.landing_copy"
                        v-model:images="form.landing_images"
                        :previews="landingPreviews"
                        :errors="form.errors"
                        :uploading="upload.processing"
                        @upload="uploadLandingImage"
                    />
                    <p
                        v-if="upload.errors.image || upload.errors.landing_key"
                        class="error"
                        role="alert"
                    >
                        {{ upload.errors.image || upload.errors.landing_key }}
                    </p>
                    <section v-if="kind === 'post'" class="cms-panel">
                        <h2>Cover image</h2>
                        <img
                            v-if="coverUrl"
                            :src="coverUrl"
                            :alt="form.cover_image_alt || 'Cover image preview'"
                            class="image-preview"
                        /><label for="cover-image">Upload cover image</label
                        ><input
                            id="cover-image"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            :disabled="upload.processing"
                            @change="uploadImage($event, 'cover')"
                        />
                        <p class="help">
                            JPG, PNG or WebP, up to 5 MB. Editorial images are
                            separate from customer libraries.
                        </p>
                        <template v-if="form.cover_image_id"
                            ><label for="cover-alt"
                                >Cover alternative text</label
                            ><input
                                id="cover-alt"
                                v-model="form.cover_image_alt"
                                maxlength="300"
                                required
                            /><button
                                type="button"
                                class="secondary"
                                @click="removeImage('cover')"
                            >
                                Remove cover
                            </button></template
                        >
                        <p
                            v-if="form.errors.cover_image_alt"
                            class="error"
                            role="alert"
                        >
                            {{ form.errors.cover_image_alt }}
                        </p>
                    </section>
                    <section
                        v-if="kind !== 'faq' && !isAuthPresentation"
                        class="cms-panel"
                    >
                        <h2>Search & social previews</h2>
                        <label for="meta-title">Search title</label
                        ><input
                            id="meta-title"
                            v-model="form.meta_title"
                            maxlength="200"
                        />
                        <p class="help">
                            {{ form.meta_title?.length || 0 }} characters ·
                            around 50–60 is a useful guide. Leave blank to use
                            the title.
                        </p>
                        <label for="meta-description">Meta description</label
                        ><textarea
                            id="meta-description"
                            v-model="form.meta_description"
                            rows="3"
                            maxlength="1000"
                        ></textarea>
                        <p class="help">
                            {{ form.meta_description?.length || 0 }} characters
                            · aim for a clear summary, usually around 140–160.
                        </p>
                        <label for="canonical-url">Canonical URL override</label
                        ><input
                            id="canonical-url"
                            v-model="form.canonical_url"
                            type="url"
                            placeholder="Leave blank for the normal public URL"
                        />
                        <p
                            v-if="form.errors.canonical_url"
                            class="error"
                            role="alert"
                        >
                            {{ form.errors.canonical_url }}
                        </p>
                        <p class="help">
                            Only public CuePath page URLs are accepted.
                        </p>
                        <label class="checkbox"
                            ><input
                                v-model="form.indexable"
                                type="checkbox"
                            />Allow search indexing</label
                        ><label class="checkbox"
                            ><input
                                v-model="form.follow_links"
                                type="checkbox"
                            />Allow crawlers to follow links</label
                        >
                        <label for="social-title">Social title</label
                        ><input
                            id="social-title"
                            v-model="form.social_title"
                            maxlength="200"
                        /><label for="social-description"
                            >Social description</label
                        ><textarea
                            id="social-description"
                            v-model="form.social_description"
                            rows="3"
                            maxlength="1000"
                        ></textarea>
                        <p class="help">
                            Blank social fields use the search title and
                            description. Articles use their cover unless you
                            upload a separate social image.
                        </p>
                        <img
                            v-if="socialUrl"
                            :src="socialUrl"
                            :alt="
                                form.social_image_alt || 'Social image preview'
                            "
                            class="image-preview"
                        /><label for="social-image">Upload social image</label
                        ><input
                            id="social-image"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            :disabled="upload.processing"
                            @change="uploadImage($event, 'social')"
                        />
                        <template v-if="form.social_image_id"
                            ><label for="social-alt"
                                >Social image alternative text</label
                            ><input
                                id="social-alt"
                                v-model="form.social_image_alt"
                                maxlength="300"
                                required
                            /><button
                                type="button"
                                class="secondary"
                                @click="removeImage('social')"
                            >
                                Remove social image
                            </button></template
                        >
                        <p
                            v-if="form.errors.social_image_alt"
                            class="error"
                            role="alert"
                        >
                            {{ form.errors.social_image_alt }}
                        </p>
                        <div class="search-preview">
                            <small>SEARCH PREVIEW</small
                            ><strong>{{
                                form.meta_title ||
                                form.title ||
                                "Your page title"
                            }}</strong>
                            <p>
                                {{
                                    form.meta_description ||
                                    "Add a helpful description for this page."
                                }}
                            </p>
                        </div>
                    </section>
                    <p
                        v-for="(error, key) in form.errors"
                        :key="key"
                        class="error"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                    <p
                        v-for="(error, key) in upload.errors"
                        :key="key"
                        class="error"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                    <button
                        type="submit"
                        :disabled="form.processing || upload.processing"
                    >
                        {{
                            form.processing
                                ? "Saving…"
                                : entry
                                  ? "Save draft"
                                  : "Create draft"
                        }}
                    </button>
                </form>
                <aside class="editor-side">
                    <section class="cms-panel">
                        <h2>Publication</h2>
                        <p>
                            <span class="content-status">{{
                                entry?.status || "New draft"
                            }}</span>
                        </p>
                        <p class="help">
                            {{
                                form.isDirty
                                    ? "You have unsaved changes."
                                    : entry?.unpublished_changes
                                      ? "The saved draft differs from the public version."
                                      : "The saved version is published."
                            }}
                        </p>
                        <p v-if="entry?.scheduled_at" class="help">
                            Scheduled: {{ date(entry.scheduled_at) }} ·
                            {{ editorialTimezone }}
                        </p>
                        <button
                            type="submit"
                            form="content-editor"
                            :disabled="form.processing || upload.processing"
                        >
                            {{ entry ? "Save draft" : "Create draft" }}
                        </button>
                        <template v-if="entry && canPublish"
                            ><button
                                type="button"
                                :disabled="
                                    form.isDirty || publication.processing
                                "
                                @click="publish('publish')"
                            >
                                Publish saved draft</button
                            ><label for="schedule-time"
                                >Schedule in {{ editorialTimezone }}</label
                            ><input
                                id="schedule-time"
                                v-model="publication.publish_at"
                                type="datetime-local"
                            /><button
                                type="button"
                                class="secondary"
                                :disabled="
                                    !publication.publish_at ||
                                    form.isDirty ||
                                    publication.processing
                                "
                                @click="publish('schedule')"
                            >
                                Schedule publication</button
                            ><button
                                v-if="
                                    entry.status === 'published' ||
                                    entry.status === 'scheduled'
                                "
                                type="button"
                                class="danger"
                                :disabled="
                                    form.isDirty || publication.processing
                                "
                                @click="publish('unpublish')"
                            >
                                Unpublish & archive
                            </button></template
                        >
                        <p v-else-if="entry" class="help">
                            A publisher or administrator must approve
                            publication.
                        </p>
                        <p v-if="entry?.status === 'archived'" class="help">
                            Archived content remains available here. Publish it
                            to make it public again.
                        </p>
                        <p
                            v-for="(error, key) in publication.errors"
                            :key="key"
                            class="error"
                            role="alert"
                        >
                            {{ error }}
                        </p>
                    </section>
                    <section v-if="revisions" class="cms-panel">
                        <h2>Revision history</h2>
                        <p class="help">
                            Restoring changes only the draft and cancels any
                            pending schedule.
                        </p>
                        <ol class="revisions">
                            <li
                                v-for="revision in revisions.data"
                                :key="revision.id"
                            >
                                <strong
                                    >v{{ revision.version }} ·
                                    {{ revision.action }}</strong
                                ><small>{{ date(revision.created_at) }}</small
                                ><small>{{
                                    revision.actor_id
                                        ? `Staff #${revision.actor_id}`
                                        : "System / import"
                                }}</small
                                ><button
                                    type="button"
                                    class="text-button"
                                    :disabled="
                                        form.isDirty || restoreForm.processing
                                    "
                                    @click="
                                        restoreForm.post(revision.restore_url, {
                                            preserveScroll: true,
                                        })
                                    "
                                >
                                    Restore to draft
                                </button>
                            </li>
                        </ol>
                        <nav
                            class="pagination"
                            aria-label="Revision pagination"
                        >
                            <Link
                                v-if="revisions.prev_page_url"
                                :href="revisions.prev_page_url"
                                >Newer</Link
                            ><Link
                                v-if="revisions.next_page_url"
                                :href="revisions.next_page_url"
                                >Older</Link
                            >
                        </nav>
                        <p
                            v-for="(error, key) in restoreForm.errors"
                            :key="key"
                            class="error"
                            role="alert"
                        >
                            {{ error }}
                        </p>
                    </section>
                </aside>
            </div>
        </template>
    </AdminShell>
</template>

<style scoped>
a {
    color: inherit;
    text-decoration: none;
}
a:hover {
    text-decoration: underline;
}
.notice {
    padding: 16px 20px;
    border: 1px solid #8b87ea66;
    background: #8b87ea15;
    border-radius: 12px;
    line-height: 1.7;
    font-size: 13px;
    margin-bottom: 24px;
}
.intro {
    color: var(--muted);
    line-height: 1.8;
    font-size: 14px;
    max-width: 700px;
}
.list-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
    margin-bottom: 24px;
}
.button,
button {
    display: inline-block;
    border: 0;
    padding: var(--cuepath-button-padding, 8px 16px);
    border-radius: var(--cuepath-button-radius, 5px);
    background: #d4ef55;
    color: #171d35;
    font-size: var(--cuepath-button-font-size, 12px);
    font-weight: var(--cuepath-button-font-weight-primary, 700);
    cursor: pointer;
    text-align: center;
    min-height: var(--cuepath-button-height, 36px);
    box-sizing: border-box;
}
.button {
    white-space: nowrap;
}
button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.secondary {
    color: var(--ink);
    background: transparent;
    border: 1px solid var(--line);
}
.danger {
    background: #d14e4e18;
    color: #cf6262;
    border: 1px solid #d14e4e55;
}
.text-button {
    min-height: 0;
    font-weight: inherit;
    background: transparent;
    color: var(--ink);
    text-decoration: underline;
    padding: 6px 0;
    font-size: 11px;
}
.search {
    margin-bottom: 24px;
}
.search > div {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}
.search input {
    max-width: 360px;
}
label,
legend {
    display: block;
    font-weight: 700;
    font-size: 12px;
    margin: 18px 0 8px;
}
input:not([type="checkbox"]),
textarea {
    width: 100%;
    min-width: 0;
    border: 1px solid var(--line);
    border-radius: 9px;
    padding: 12px;
    color: var(--ink);
    background: var(--paper);
    font-size: 14px;
    line-height: 1.6;
}
input[readonly] {
    opacity: 0.65;
}
textarea {
    resize: vertical;
}
.body-label {
    font-size: 12px;
    font-weight: 700;
    margin: 22px 0 10px;
}
.body-input {
    font-family: monospace;
    font-size: 13px;
}
input[type="file"] {
    font-size: 12px;
    padding: 10px;
}
.help,
small {
    color: var(--muted);
    font-size: 11px;
    line-height: 1.8;
}
small {
    display: block;
    margin-top: 4px;
}
.help {
    margin: 8px 0 14px;
}
.error {
    color: #cf6262;
    font-size: 12px;
    line-height: 1.6;
    margin: 10px 0;
    overflow-wrap: anywhere;
}
fieldset {
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: 0 16px 16px;
    margin: 20px 0;
}
.checkbox {
    display: flex;
    align-items: center;
    gap: 10px;
    font-weight: 500;
    text-transform: capitalize;
    line-height: 1.8;
}
.checkbox input {
    accent-color: #8b87ea;
    width: 16px;
    height: 16px;
}
.editor-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
    justify-content: space-between;
    font-size: 12px;
    color: var(--muted);
    margin-bottom: 24px;
}
.editor-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 280px;
    gap: 24px;
    align-items: start;
}
.editor-main,
.editor-side {
    min-width: 0;
}
.editor-side {
    display: grid;
    gap: 20px;
}
.cms-panel {
    border: 1px solid var(--line);
    border-radius: 16px;
    padding: 24px;
    background: var(--paper);
    margin-bottom: 24px;
}
.cms-panel h2 {
    font-size: 16px;
    margin: 0 0 20px;
}
.editor-side .cms-panel {
    margin-bottom: 0;
}
.editor-side .cms-panel > button {
    display: block;
    width: 100%;
    margin: 12px 0;
}
.image-preview {
    width: 100%;
    max-height: 240px;
    object-fit: contain;
    border: 1px solid var(--line);
    border-radius: 10px;
    margin-bottom: 12px;
}
.search-preview {
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: 16px;
    margin-top: 24px;
    overflow-wrap: anywhere;
}
.search-preview strong {
    display: block;
    font-size: 18px;
    margin-top: 8px;
    color: #8988de;
}
.search-preview p {
    font-size: 12px;
    line-height: 1.7;
    margin-top: 8px;
    color: var(--muted);
}
.table-wrap {
    overflow-x: auto;
    border: 1px solid var(--line);
    border-radius: 14px;
    background: var(--paper);
}
table {
    width: 100%;
    border-collapse: collapse;
    text-align: left;
    font-size: 12px;
}
th,
td {
    padding: 18px;
    border-bottom: 1px solid var(--line);
    vertical-align: top;
    line-height: 1.7;
}
th {
    font-size: 10px;
    text-transform: uppercase;
    color: var(--muted);
    background: var(--back);
}
tbody tr:last-child td {
    border-bottom: 0;
}
td:first-child {
    min-width: 210px;
}
td:last-child {
    white-space: nowrap;
}
.content-status {
    display: inline-block;
    border: 1px solid var(--line);
    padding: 3px 8px;
    border-radius: 20px;
    font-size: 10px;
}
.pagination {
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
    justify-content: space-between;
    font-size: 12px;
    color: var(--muted);
    margin-top: 20px;
}
.pagination div {
    display: flex;
    gap: 20px;
}
.empty {
    padding: 40px 24px;
    color: var(--muted);
    font-size: 13px;
}
.revisions {
    list-style: none;
    padding: 0;
    margin: 0;
}
.revisions li {
    padding: 14px 0;
    border-bottom: 1px solid var(--line);
    font-size: 12px;
}
a:focus-visible,
button:focus-visible,
input:focus-visible,
textarea:focus-visible,
.table-wrap:focus-visible {
    outline: 3px solid #8b87ea;
    outline-offset: 3px;
}
@media (max-width: 1120px) {
    .editor-grid {
        grid-template-columns: minmax(0, 1fr);
    }
    .editor-side {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 680px) {
    .editor-side {
        grid-template-columns: 1fr;
    }
    .cms-panel {
        padding: 20px;
    }
    .list-toolbar {
        align-items: flex-start;
        flex-direction: column;
        gap: 14px;
    }
}

@media (pointer: coarse), (max-width: 600px) {
    button:not(.text-button),
    .button {
        min-height: var(--cuepath-button-touch-size, 44px);
        min-width: var(--cuepath-button-touch-size, 44px);
    }
}

form button[type="submit"],
form button:not([type]) {
    min-height: var(--cuepath-button-height-lg, 44px);
    padding: var(--cuepath-button-padding-lg, 10px 18px);
    font-size: var(--cuepath-button-font-size-lg, 14px);
}
</style>
