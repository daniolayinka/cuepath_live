<?php

namespace App\Http\Controllers;

use App\AdminAudit;
use App\CampaignService;
use App\MarketingAutomations;
use App\PublicContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminAutomationController extends Controller
{
    public function index(Request $request): Response
    {
        $rules = DB::table('marketing_automation_rules')->orderBy('id')->get()->map(function ($rule): array {
            $campaigns = DB::table('email_campaigns')->where('automation_rule_id', $rule->id);

            return [...(array) $rule, 'template' => app(CampaignService::class)->decode($rule->template),
                'campaign_count' => (clone $campaigns)->count(), 'latest_campaign_id' => (clone $campaigns)->max('id'),
                'recipient_count' => DB::table('marketing_automation_deliveries')->where('rule_id', $rule->id)->count()];
        });

        return Inertia::render('AdminAutomations', [...app(PublicContent::class)->adminProps($request->user()),
            'canManageRules' => $request->user()->can('admin.send_campaigns'), 'rules' => $rules, 'types' => MarketingAutomations::TYPES, 'status' => $request->session()->get('status'),
            'saveUrl' => route('admin.automations'), 'campaignUrl' => route('admin.campaigns')]);
    }

    public function save(Request $request, MarketingAutomations $automations, ?int $rule = null): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'trigger' => ['required', Rule::in(array_keys(MarketingAutomations::TYPES)), Rule::unique('marketing_automation_rules', 'trigger')->ignore($rule)],
            'subject' => ['required', 'string', 'max:200', 'not_regex:/[\r\n]/'], 'preheader' => ['nullable', 'string', 'max:250'],
            'body' => ['required', 'string', 'min:10', 'max:5000'], 'version' => ['required', 'integer', 'min:0'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        DB::transaction(function () use ($rule, $data, $request, $automations): void {
            $record = $rule ? DB::table('marketing_automation_rules')->where('id', $rule)->lockForUpdate()->first() : null;
            abort_if($rule && ! $record, 404);
            if ($record && ($record->version !== $data['version'] || $record->trigger !== $data['trigger'])) {
                throw ValidationException::withMessages(['version' => 'This rule changed. Reload before saving.']);
            }
            $values = ['name' => $data['name'], 'trigger' => $data['trigger'], 'template' => json_encode(array_intersect_key($data, array_flip(['subject', 'preheader', 'body'])), JSON_THROW_ON_ERROR),
                'enabled' => false, 'approved_by' => null, 'version' => ($record->version ?? 0) + 1, 'updated_at' => now()];
            if ($record) {
                $automations->cancelPending($rule);
                DB::table('marketing_automation_rules')->where('id', $rule)->update($values);
            } else {
                $rule = DB::table('marketing_automation_rules')->insertGetId([...$values, 'created_at' => now()]);
            }
            AdminAudit::record($request->user()->id, 'automation.save', details: ['rule_id' => $rule, 'reason' => $data['reason']]);
        });

        return back()->with('status', 'Automation saved paused. Preview its content, then explicitly enable it when ready. Pending messages from an earlier version were cancelled.');
    }

    public function action(Request $request, int $rule, MarketingAutomations $automations): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['enable', 'pause'])], 'version' => ['required', 'integer'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        DB::transaction(function () use ($data, $rule, $request, $automations): void {
            $record = DB::table('marketing_automation_rules')->where('id', $rule)->lockForUpdate()->first();
            abort_unless($record, 404);
            if ($record->version !== $data['version']) {
                throw ValidationException::withMessages(['version' => 'This rule changed. Reload before continuing.']);
            }
            $enabled = $data['action'] === 'enable';
            if ((bool) $record->enabled === $enabled) {
                return;
            }
            $automations->cancelPending($rule);
            DB::table('marketing_automation_rules')->where('id', $rule)->update(['enabled' => $enabled, 'approved_by' => $enabled ? $request->user()->id : null, 'version' => $record->version + 1, 'updated_at' => now()]);
            AdminAudit::record($request->user()->id, 'automation.'.$data['action'], details: ['rule_id' => $rule, 'reason' => $data['reason']]);
        });

        return back()->with('status', $data['action'] === 'enable' ? 'Automation enabled. The scheduler will queue eligible customers; only currently eligible customers are selected.' : 'Automation paused. Pending messages were cancelled; transmitted emails cannot be recalled.');
    }

    public function preview(Request $request, int $rule, MarketingAutomations $automations, CampaignService $campaigns): \Illuminate\Http\Response
    {
        $record = DB::table('marketing_automation_rules')->find($rule);
        abort_unless($record, 404);
        $draft = $automations->draft($record->trigger, $campaigns->decode($record->template));

        return response()->view('emails.campaign', $campaigns->messageData($draft))->header('Cache-Control', 'no-store');
    }
}
