<script setup>
import { computed, ref, watch, onMounted, onUnmounted } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import AdminShell from "../Components/AdminShell.vue";
import ArticleBlockEditor from "../Components/ArticleBlockEditor.vue";
import CampaignAudienceFields from "../Components/CampaignAudienceFields.vue";
const props = defineProps({
    navigation: Array,
    staffRole: String,
    urls: Object,
    mode: String,
    records: Object,
    campaign: Object,
    draft: Object,
    canSend: Boolean,
    canReview: Boolean,
    status: String,
    audienceDefaults: Object,
    planOptions: Array,
    campaignOptions: Array,
    campaignUrl: String,
    segmentUrl: String,
    segments: Array,
    cooldownHours: Number,
    workerConnection: String,
    recipients: Object,
    stats: Object,
    statusCounts: Object,
    linkStats: Array,
    draftBodyHtml: String,
    bodyImagePreviews: Object,
    uploadUrl: String,
    uploadedAsset: Object,
    embedHosts: Array,
    posts: Array,
    sourceEditUrl: String,
    saveUrl: String,
    actionUrl: String,
    previewUrl: String,
    testUrl: String,
});
const copy = (value) => JSON.parse(JSON.stringify(value));
const initial = () => ({
    ...props.draft,
    body_format: "blocks",
    body_blocks: props.draft?.body_blocks || [],
    version: props.campaign?.version || null,
    audience_rules: props.draft?.audience_rules || copy(props.audienceDefaults),
});
const form = useForm(initial());
const action = useForm({
    version: props.campaign?.version,
    action: "review",
    scheduled_at: "",
});
const testForm = useForm({});
const upload = useForm({ image: null, slot: "body", block_id: null });
const images = ref({ ...props.bodyImagePreviews });
const selectedSegment = ref("");
const selectedSource = ref(props.draft?.source_entry_id || "");
const segmentId = ref(null);
const segment = useForm({
    name: "",
    version: 0,
    rules: copy(props.audienceDefaults),
});
const locked = computed(
    () =>
        props.campaign &&
        (props.campaign.started_at ||
            ["queued", "sending", "completed", "cancelled", "paused"].includes(
                props.campaign.status,
            )),
);
const date = (value) =>
    value
        ? new Date(
              value.includes("T") ? value : value.replace(" ", "T") + "Z",
          ).toLocaleString("en-NG", {
              dateStyle: "medium",
              timeStyle: "short",
              timeZone: "Africa/Lagos",
          })
        : "—";
const label = (value) => value?.replaceAll("_", " ");
watch(
    () => [props.campaign?.id, props.campaign?.version, props.mode],
    () => {
        form.defaults(initial());
        form.reset();
        form.clearErrors();
        action.version = props.campaign?.version;
        action.clearErrors();
        images.value = { ...props.bodyImagePreviews };
    },
);
watch(
    () => props.uploadedAsset,
    (asset) => {
        if (!asset || asset.slot !== "body") return;
        images.value[asset.id] = asset.url;
        form.body_blocks = form.body_blocks.map((block) =>
            block.id === asset.block_id
                ? { ...block, asset_id: asset.id }
                : block,
        );
    },
);
function save() {
    props.campaign
        ? form.put(props.saveUrl, { preserveScroll: true })
        : form.post(props.saveUrl);
}
function act(value) {
    action.action = value;
    action.post(props.actionUrl, { preserveScroll: true });
}
function uploadImage(image, blockId) {
    upload.image = image;
    upload.block_id = blockId;
    upload.post(props.uploadUrl, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => upload.reset("image", "block_id"),
    });
}
function chooseSegment() {
    const value = props.segments.find(
        (item) => String(item.id) === selectedSegment.value,
    );
    if (value) form.audience_rules = copy(value.rules);
}
function editSegment(value) {
    segmentId.value = value.id;
    segment.defaults({
        name: value.name,
        version: value.version,
        rules: copy(value.rules),
    });
    segment.reset();
    segment.clearErrors();
}
function saveSegment() {
    segmentId.value
        ? segment.put(props.segmentUrl + "/" + segmentId.value, {
              preserveScroll: true,
          })
        : segment.post(props.segmentUrl, { preserveScroll: true });
}
function refresh() {
    router.reload({
        only: ["campaign", "recipients", "stats", "statusCounts", "linkStats"],
        preserveScroll: true,
    });
}
let timer;
onMounted(() => {
    timer = setInterval(() => {
        if (
            props.mode === "edit" &&
            props.campaign &&
            !form.isDirty &&
            !document.hidden &&
            ["queued", "sending", "completed"].includes(props.campaign.status)
        )
            refresh();
    }, 15000);
});
onUnmounted(() => clearInterval(timer));
</script>
<template>
    <AdminShell
        :navigation="navigation"
        :staff-role="staffRole"
        :urls="urls"
        section="campaigns"
        :title="mode === 'segments' ? 'Audience segments' : 'Campaigns'"
        :badge="canSend ? 'Campaign management' : 'Campaign drafting'"
    >
        <p v-if="status" class="campaign-notice" role="status">{{ status }}</p>
        <template v-if="mode === 'list'">
            <div class="campaign-toolbar">
                <p class="intro">
                    Create email-only campaigns, send an existing blog, or
                    prepare a blog and email together. Recipients and content
                    are frozen at review.
                </p>
                <Link class="button" :href="campaignUrl + '/new'"
                    >Create campaign</Link
                ><Link v-if="canSend" :href="segmentUrl">Saved segments →</Link>
            </div>
            <div class="campaign-table" tabindex="0">
                <table>
                    <thead>
                        <tr>
                            <th>Campaign</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th>Scheduled</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="record in records.data" :key="record.id">
                            <td>
                                <Link :href="campaignUrl + '/' + record.id"
                                    ><strong>{{ record.name }}</strong></Link
                                ><small
                                    >Created
                                    {{ date(record.created_at) }}</small
                                >
                            </td>
                            <td>{{ label(record.mode) }}</td>
                            <td>
                                <span class="campaign-status">{{
                                    record.status
                                }}</span>
                            </td>
                            <td>{{ date(record.scheduled_at) }}</td>
                            <td>
                                <Link :href="campaignUrl + '/' + record.id"
                                    >Open →</Link
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="!records.data.length" class="empty">
                    No campaigns yet.
                </p>
            </div>
            <nav class="pagination" aria-label="Campaign pagination">
                <span>{{ records.total }} campaigns</span>
                <div>
                    <Link
                        v-if="records.prev_page_url"
                        :href="records.prev_page_url"
                        >Newer</Link
                    ><Link
                        v-if="records.next_page_url"
                        :href="records.next_page_url"
                        >Older</Link
                    >
                </div>
            </nav>
        </template>
        <template v-else-if="mode === 'segments'">
            <div class="campaign-toolbar">
                <p class="intro">
                    Save combinations of subscription, usage, plan, role, tags
                    and engagement filters. A campaign copies the rules; later
                    segment edits never alter a reviewed audience.
                </p>
                <Link :href="campaignUrl">← Campaigns</Link>
            </div>
            <div class="segment-list">
                <button
                    v-for="item in segments"
                    :key="item.id"
                    type="button"
                    class="secondary"
                    @click="editSegment(item)"
                >
                    {{ item.name }} · v{{ item.version }}</button
                ><button
                    type="button"
                    class="secondary"
                    @click="
                        segmentId = null;
                        segment.defaults({
                            name: '',
                            version: 0,
                            rules: copy(audienceDefaults),
                        });
                        segment.reset();
                    "
                >
                    New segment
                </button>
            </div>
            <form class="campaign-panel" @submit.prevent="saveSegment">
                <h2>{{ segmentId ? "Edit segment" : "Create segment" }}</h2>
                <label
                    >Segment name<input
                        v-model="segment.name"
                        maxlength="100"
                        required /></label
                ><CampaignAudienceFields
                    v-model="segment.rules"
                    :plan-options="planOptions"
                    :campaign-options="campaignOptions"
                />
                <p
                    v-for="(error, key) in segment.errors"
                    :key="key"
                    class="campaign-error"
                    role="alert"
                >
                    {{ error }}
                </p>
                <button :disabled="segment.processing">Save segment</button>
            </form>
        </template>
        <template v-else>
            <div class="campaign-toolbar">
                <Link :href="campaignUrl">← All campaigns</Link
                ><a
                    v-if="previewUrl && !form.isDirty"
                    :href="previewUrl"
                    target="_blank"
                    rel="noopener"
                    >Preview saved email ↗</a
                ><Link
                    v-if="campaign"
                    :href="campaignUrl + '/new?duplicate=' + campaign.id"
                    >Duplicate campaign</Link
                ><button
                    v-if="campaign"
                    type="button"
                    class="secondary"
                    @click="refresh"
                >
                    Refresh report
                </button>
            </div>
            <p v-if="campaign?.pause_reason" class="campaign-notice">
                Paused: {{ campaign.pause_reason }}
            </p>
            <div class="campaign-editor-grid">
                <form
                    id="campaign-form"
                    class="campaign-main"
                    @submit.prevent="save"
                >
                    <fieldset :disabled="Boolean(locked)">
                        <section class="campaign-panel">
                            <h2>Campaign setup</h2>
                            <label
                                >Internal campaign name<input
                                    v-model="form.name"
                                    maxlength="150"
                                    required /></label
                            ><label
                                >Campaign type<select
                                    v-model="form.mode"
                                    :disabled="Boolean(campaign)"
                                >
                                    <option value="email_only">
                                        Email only · no blog publication
                                    </option>
                                    <option value="from_blog">
                                        Email from an existing blog
                                    </option>
                                    <option value="blog_and_email">
                                        Create a blog draft and email together
                                    </option>
                                </select></label
                            ><template
                                v-if="!campaign && form.mode === 'from_blog'"
                                ><label
                                    >Select blog<select
                                        v-model="selectedSource"
                                    >
                                        <option value="">
                                            Choose an article
                                        </option>
                                        <option
                                            v-for="post in posts"
                                            :key="post.id"
                                            :value="post.id"
                                        >
                                            {{ post.title }} · {{ post.status }}
                                        </option>
                                    </select></label
                                ><button
                                    type="button"
                                    class="secondary"
                                    :disabled="!selectedSource"
                                    @click="
                                        router.get(campaignUrl + '/new', {
                                            source: selectedSource,
                                        })
                                    "
                                >
                                    Load blog content into email
                                </button></template
                            ><template
                                v-if="
                                    !campaign && form.mode === 'blog_and_email'
                                "
                                ><label
                                    >Blog title<input
                                        v-model="form.blog_title"
                                        maxlength="200"
                                        required /></label
                                ><label
                                    >Blog URL slug<input
                                        v-model="form.blog_slug"
                                        maxlength="160"
                                        pattern="[a-z0-9]+(-[a-z0-9]+)*"
                                        required /></label
                                ><label
                                    >Blog excerpt<textarea
                                        v-model="form.blog_excerpt"
                                        maxlength="1000"
                                        rows="3"
                                        required
                                    ></textarea></label
                                ><label
                                    >Blog author<input
                                        v-model="form.blog_author"
                                        maxlength="120"
                                        required /></label
                            ></template>
                            <p v-if="sourceEditUrl" class="help">
                                <a
                                    :href="sourceEditUrl"
                                    target="_blank"
                                    rel="noopener"
                                    >Open linked blog editor ↗</a
                                >. Publish the blog separately before reviewing
                                this email audience. Email copy stays
                                independent after creation.
                            </p>
                            <label
                                >Email subject<input
                                    v-model="form.subject"
                                    maxlength="200"
                                    required /></label
                            ><label
                                >Email preview text<input
                                    v-model="form.preheader"
                                    maxlength="250"
                                    placeholder="Short text shown next to the subject"
                            /></label>
                        </section>
                        <section class="campaign-panel">
                            <h2>Email content</h2>
                            <p class="help">
                                Use the visual editor. Interactive iframes
                                become links in the email; they remain
                                interactive on the blog.
                            </p>
                            <ArticleBlockEditor
                                :key="`${campaign?.id || 'new'}-${campaign?.version || 0}`"
                                v-model="form.body_blocks"
                                :legacy-html="draftBodyHtml"
                                :image-previews="images"
                                :uploading="upload.processing"
                                :embed-hosts="embedHosts"
                                @upload="uploadImage"
                            />
                        </section>
                        <section v-if="canSend" class="campaign-panel">
                            <h2>Audience selection</h2>
                            <label v-if="segments.length"
                                >Copy a saved segment<select
                                    v-model="selectedSegment"
                                    @change="chooseSegment"
                                >
                                    <option value="">Choose saved rules</option>
                                    <option
                                        v-for="item in segments"
                                        :key="item.id"
                                        :value="String(item.id)"
                                    >
                                        {{ item.name }}
                                    </option>
                                </select></label
                            ><CampaignAudienceFields
                                v-model="form.audience_rules"
                                :plan-options="planOptions"
                                :campaign-options="campaignOptions"
                            />
                            <p class="help">
                                A {{ cooldownHours }}-hour contact cooldown also
                                excludes recently emailed customers. Recipients
                                are deduplicated by email. Review freezes the
                                current list; opt-outs and segment eligibility
                                are checked again when sending.
                            </p>
                            <Link :href="segmentUrl"
                                >Manage saved segments →</Link
                            >
                        </section>
                    </fieldset>
                    <p
                        v-for="(error, key) in form.errors"
                        :key="key"
                        class="campaign-error"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                    <p
                        v-for="(error, key) in upload.errors"
                        :key="key"
                        class="campaign-error"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                    <button
                        v-if="!locked"
                        :disabled="form.processing || upload.processing"
                    >
                        {{
                            campaign
                                ? "Save campaign draft"
                                : "Create campaign draft"
                        }}
                    </button>
                </form>
                <aside class="campaign-side">
                    <section class="campaign-panel">
                        <h2>Review & send</h2>
                        <span class="campaign-status">{{
                            campaign?.status || "New draft"
                        }}</span>
                        <p class="help">
                            {{
                                form.isDirty
                                    ? "Save your changes before previewing or sending."
                                    : "The saved version is used for preview, review and sending."
                            }}
                        </p>
                        <button
                            v-if="!locked"
                            type="submit"
                            form="campaign-form"
                            :disabled="form.processing || upload.processing"
                        >
                            {{
                                campaign
                                    ? "Save campaign draft"
                                    : "Create campaign draft"
                            }}</button><template v-if="campaign"
                            ><button
                                type="button"
                                class="secondary"
                                :disabled="form.isDirty || testForm.processing"
                                @click="
                                    testForm.post(testUrl, {
                                        preserveScroll: true,
                                    })
                                "
                            >
                                Send test to my staff email
                            </button></template
                        ><template v-if="campaign && canSend"
                            ><button
                                v-if="!locked"
                                type="button"
                                :disabled="
                                    !canReview ||
                                    form.isDirty ||
                                    action.processing
                                "
                                @click="act('review')"
                            >
                                Review and freeze recipients
                            </button>
                            <p v-if="!locked && !canReview" class="help">
                                Another marketing manager or administrator must
                                review this full-list campaign.
                            </p>
                            <template v-if="campaign.status === 'reviewed'"
                                ><p class="help">
                                    <strong
                                        >{{ stats?.recipients || 0 }} reviewed
                                        recipients.</strong
                                    >
                                    Inspect the list below before sending.
                                </p>
                                <button
                                    type="button"
                                    :disabled="
                                        form.isDirty || action.processing
                                    "
                                    @click="act('send')"
                                >
                                    Send reviewed campaign</button
                                ><label
                                    >Send time · Africa/Lagos<input
                                        v-model="action.scheduled_at"
                                        type="datetime-local" /></label
                                ><button
                                    type="button"
                                    class="secondary"
                                    :disabled="
                                        !action.scheduled_at ||
                                        form.isDirty ||
                                        action.processing
                                    "
                                    @click="act('schedule')"
                                >
                                    Schedule reviewed campaign
                                </button></template
                            >
                            <p v-if="campaign.scheduled_at" class="help">
                                Scheduled {{ date(campaign.scheduled_at) }} ·
                                Africa/Lagos
                            </p>
                            <button
                                v-if="campaign.status === 'paused'"
                                type="button"
                                :disabled="action.processing"
                                @click="act('resume')"
                            >
                                Resume approved recipients</button
                            ><button
                                v-if="
                                    !['completed', 'cancelled'].includes(
                                        campaign.status,
                                    )
                                "
                                type="button"
                                class="danger"
                                :disabled="action.processing"
                                @click="act('cancel')"
                            >
                                Cancel remaining sends
                            </button></template
                        >
                        <p v-else-if="campaign" class="help">
                            A marketing manager or administrator must review
                            recipients and approve sending.
                        </p>
                        <p class="help">
                            Campaigns use the {{ workerConnection }} / campaigns
                            queue. The worker must be running. Scheduled
                            campaigns also need Laravel's scheduler.
                        </p>
                        <p
                            v-for="(error, key) in action.errors"
                            :key="key"
                            class="campaign-error"
                            role="alert"
                        >
                            {{ error }}
                        </p>
                        <p
                            v-for="(error, key) in testForm.errors"
                            :key="key"
                            class="campaign-error"
                            role="alert"
                        >
                            {{ error }}
                        </p>
                    </section>
                </aside>
            </div>
            <section v-if="campaign" class="campaign-panel">
                <h2>Campaign report</h2>
                <p class="help">
                    Recorded opens are tracking signals, not confirmed human
                    reads. Accepted means mail transport acceptance; delivery
                    requires a signed mail-provider event. Test emails are
                    excluded. Subscription associations use verified live
                    payments from checkouts started within seven days of a
                    tracked campaign click.
                </p>
                <div class="report-metrics">
                    <article
                        v-for="[key, text] in [
                            ['recipients', 'Reviewed recipients'],
                            ['accepted', 'Transport accepted'],
                            ['delivered', 'Provider-confirmed delivery'],
                            ['unique_opens', 'Recipients with recorded opens'],
                            ['total_opens', 'Total recorded opens'],
                            ['unique_clicks', 'Recipients with clicks'],
                            ['total_clicks', 'Total recorded clicks'],
                            ['unsubscribed', 'Unsubscribed'],
                            ['conversions', 'Subscription completions'],
                        ]"
                        :key="key"
                    >
                        <small>{{ text }}</small><strong>{{
                            stats?.[key] || 0
                        }}</strong>
                    </article>
                </div>
                <div class="status-counts">
                    <span v-for="(count, key) in statusCounts" :key="key"
                        >{{ label(key) }} <strong>{{ count }}</strong></span
                    >
                </div>
                <div
                    v-if="recipients"
                    class="campaign-table"
                    tabindex="0"
                    aria-label="Campaign recipient report"
                >
                    <table>
                        <thead>
                            <tr>
                                <th>Recipient</th>
                                <th>Send status</th>
                                <th>Opens</th>
                                <th>Clicks</th>
                                <th>Subscription</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="recipient in recipients.data"
                                :key="recipient.id"
                            >
                                <td>
                                    {{ recipient.email
                                    }}<small
                                        >Account #{{ recipient.user_id }}</small
                                    >
                                </td>
                                <td>
                                    {{ label(recipient.status)
                                    }}<small v-if="recipient.reason">{{
                                        recipient.reason
                                    }}</small
                                    ><small
                                        >Accepted
                                        {{ date(recipient.accepted_at) }}</small
                                    >
                                </td>
                                <td>
                                    {{ recipient.open_count }} recorded<small
                                        >First
                                        {{
                                            date(recipient.first_opened_at)
                                        }}</small
                                    ><small
                                        >Last
                                        {{
                                            date(recipient.last_opened_at)
                                        }}</small
                                    >
                                </td>
                                <td>
                                    {{ recipient.click_count }} recorded<small
                                        >Last
                                        {{
                                            date(recipient.last_clicked_at)
                                        }}</small
                                    >
                                </td>
                                <td>
                                    {{
                                        recipient.converted_at
                                            ? "Verified payment associated"
                                            : "No associated payment"
                                    }}<small>{{
                                        date(recipient.converted_at)
                                    }}</small>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-if="!recipients.data.length" class="empty">
                        Review the audience to create the recipient list.
                    </p>
                </div>
                <nav
                    v-if="recipients"
                    class="pagination"
                    aria-label="Recipient pagination"
                >
                    <span>{{ recipients.total }} recipients</span>
                    <div>
                        <Link
                            v-if="recipients.prev_page_url"
                            :href="recipients.prev_page_url"
                            >Previous</Link
                        ><Link
                            v-if="recipients.next_page_url"
                            :href="recipients.next_page_url"
                            >Next</Link
                        >
                    </div>
                </nav>
                <p v-if="!canSend" class="help">
                    Individual recipient records are visible to marketing
                    managers and administrators.
                </p>
                <div
                    v-if="linkStats?.length"
                    class="campaign-table"
                    tabindex="0"
                >
                    <table>
                        <thead>
                            <tr>
                                <th>Tracked destination</th>
                                <th>Recorded clicks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="link in linkStats" :key="link.url">
                                <td class="link-destination">{{ link.url }}</td>
                                <td>{{ link.clicks }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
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
.intro,
.help,
small {
    color: var(--muted);
    line-height: 1.8;
}
.intro {
    font-size: 14px;
    max-width: 750px;
}
.help,
small {
    font-size: 11px;
}
small {
    display: block;
    margin-top: 4px;
}
.campaign-notice {
    padding: 16px 20px;
    border: 1px solid #8b87ea66;
    background: #8b87ea15;
    border-radius: 12px;
    line-height: 1.8;
    font-size: 13px;
    margin-bottom: 24px;
}
.campaign-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 20px;
    justify-content: space-between;
    margin-bottom: 24px;
    font-size: 12px;
}
.campaign-panel {
    border: 1px solid var(--line);
    border-radius: 15px;
    background: var(--paper);
    padding: 24px;
    margin-bottom: 24px;
    min-width: 0;
}
h2 {
    font-size: 17px;
    margin: 0 0 18px;
}
label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    margin: 16px 0 8px;
}
input,
select,
textarea {
    width: 100%;
    min-width: 0;
    padding: 12px;
    margin-top: 8px;
    border: 1px solid var(--line);
    border-radius: 8px;
    color: var(--ink);
    background: var(--paper);
    font-size: 13px;
    line-height: 1.7;
}
textarea {
    resize: vertical;
}
button,
.button {
    display: inline-block;
    border: 0;
    border-radius: var(--cuepath-button-radius, 5px);
    background: #d4ef55;
    color: #171d35;
    font-size: var(--cuepath-button-font-size, 12px);
    font-weight: var(--cuepath-button-font-weight-primary, 700);
    padding: var(--cuepath-button-padding, 8px 16px);
    cursor: pointer;
    min-height: var(--cuepath-button-height, 36px);
    box-sizing: border-box;
}
button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.secondary {
    border: 1px solid var(--line);
    color: var(--ink);
    background: transparent;
}
.danger {
    border: 1px solid #d0606055;
    color: #d06060;
    background: #d0606010;
}
.campaign-status {
    display: inline-block;
    padding: 4px 9px;
    border: 1px solid var(--line);
    border-radius: 20px;
    font-size: 11px;
}
.campaign-editor-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 280px;
    gap: 24px;
    align-items: start;
}
.campaign-main,
.campaign-side {
    min-width: 0;
}
.campaign-main > fieldset {
    border: 0;
    margin: 0;
    padding: 0;
    min-width: 0;
}
.campaign-side .campaign-panel > button {
    display: block;
    width: 100%;
    margin: 14px 0;
}
.campaign-error {
    color: #cf6262;
    font-size: 12px;
    line-height: 1.8;
    margin: 12px 0;
}
.campaign-table {
    width: 100%;
    overflow-x: auto;
    border: 1px solid var(--line);
    border-radius: 12px;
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
    padding: 16px;
    border-bottom: 1px solid var(--line);
    vertical-align: top;
    line-height: 1.7;
}
th {
    background: var(--back);
    color: var(--muted);
    font-size: 10px;
    text-transform: uppercase;
}
td:first-child {
    min-width: 190px;
}
tbody tr:last-child td {
    border-bottom: 0;
}
.pagination {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 20px;
    margin: 20px 0;
    color: var(--muted);
    font-size: 12px;
}
.pagination > div {
    display: flex;
    gap: 20px;
}
.empty {
    padding: 32px 20px;
    color: var(--muted);
    font-size: 12px;
}
.report-metrics {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin: 24px 0;
}
.report-metrics article {
    padding: 20px;
    border: 1px solid var(--line);
    border-radius: 10px;
}
.report-metrics strong {
    display: block;
    font-size: 30px;
    margin-top: 12px;
}
.status-counts {
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
    font-size: 12px;
    margin: 22px 0;
}
.status-counts > span {
    border: 1px solid var(--line);
    padding: 8px 12px;
    border-radius: 8px;
}
.segment-list {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 24px;
}
.link-destination {
    overflow-wrap: anywhere;
    max-width: 700px;
}
a:focus-visible,
button:focus-visible,
input:focus-visible,
select:focus-visible,
textarea:focus-visible,
.campaign-table:focus-visible {
    outline: 3px solid #8b87ea;
    outline-offset: 3px;
}
@media (max-width: 1120px) {
    .campaign-editor-grid {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 600px) {
    .report-metrics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }
    .report-metrics article {
        padding: 14px;
    }
    .campaign-panel {
        padding: 18px;
    }
}

@media (pointer: coarse), (max-width: 600px) {
    button,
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
