<?php

namespace App\Http\Controllers;

use App\Http\Requests\OutreachTemplateRequest;
use App\Models\OutreachTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Admin pages for the outreach message templates the send helper fills in.
 */
class OutreachTemplatesController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'can:admin']);
        parent::__construct();
    }

    public function index(): View
    {
        return view('outreach.templates.index-tw', [
            'templates' => OutreachTemplate::query()->orderBy('channel')->orderBy('sort')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('outreach.templates.form-tw', [
            'template' => new OutreachTemplate(['channel' => 'email', 'sort' => 0, 'is_follow_up' => false]),
        ]);
    }

    public function store(OutreachTemplateRequest $request): RedirectResponse
    {
        $template = OutreachTemplate::create($this->attributes($request));

        flash()->success('Saved', 'Template "'.$template->name.'" created.');

        return redirect()->route('outreach.templates.index');
    }

    public function edit(OutreachTemplate $template): View
    {
        return view('outreach.templates.form-tw', ['template' => $template]);
    }

    public function update(OutreachTemplateRequest $request, OutreachTemplate $template): RedirectResponse
    {
        $template->update($this->attributes($request));

        flash()->success('Saved', 'Template "'.$template->name.'" updated.');

        return redirect()->route('outreach.templates.index');
    }

    public function destroy(OutreachTemplate $template): RedirectResponse
    {
        $template->delete();

        flash()->success('Deleted', 'Template "'.$template->name.'" deleted.');

        return redirect()->route('outreach.templates.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(OutreachTemplateRequest $request): array
    {
        $data = $request->validated();
        $data['is_follow_up'] = $request->boolean('is_follow_up');
        $data['sort'] = (int) ($data['sort'] ?? 0);
        if ($data['channel'] === 'instagram') {
            $data['subject'] = null;
        }

        return $data;
    }
}
