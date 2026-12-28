<?php

use App\Enums\ApplicationStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\MessageTemplate;
use Database\Seeders\MessageTemplateSeeder;
use Inertia\Testing\AssertableInertia as Assert;

function templateData(array $overrides = []): array
{
    return ['title' => 'نقص الصور', 'status' => 'requires_correction', 'body' => "الطالب {اسم_الطالب} رقم {رقم_الطالب}\nالناقص: {فراغ}", ...$overrides];
}

it('adds, edits and deletes messages, and audits each', function () {
    $this->actingAs(staffWith(Role::Administrator));

    $this->post(route('admin.message-templates.store'), templateData())->assertSessionHasNoErrors();

    $template = MessageTemplate::query()->sole();
    expect($template->status)->toBe(ApplicationStatus::RequiresCorrection);

    $this->put(route('admin.message-templates.update', $template), templateData(['title' => 'عنوان جديد', 'status' => 'rejected']))
        ->assertSessionHasNoErrors();

    expect($template->fresh()->title)->toBe('عنوان جديد')
        ->and($template->fresh()->status)->toBe(ApplicationStatus::Rejected);

    $this->delete(route('admin.message-templates.destroy', $template))->assertSessionHasNoErrors();

    expect(MessageTemplate::query()->count())->toBe(0);

    foreach (['created', 'updated', 'deleted'] as $action) {
        expect(AuditEvent::query()->where('action', 'message_template.'.$action)->exists())->toBeTrue();
    }
});

it('refuses a mistyped placeholder and any other status', function () {
    $this->actingAs(staffWith(Role::Administrator));

    $this->post(route('admin.message-templates.store'), templateData(['body' => 'مرحبا {الاسم}']))->assertSessionHasErrors('body');
    $this->post(route('admin.message-templates.store'), templateData(['status' => 'withdrawn']))->assertSessionHasErrors('status');

    expect(MessageTemplate::query()->count())->toBe(0);
});

it('leaves messages to those who manage the settings page', function () {
    $template = MessageTemplate::query()->create(templateData());

    $this->actingAs(staffWith(Role::Supervisor));

    $this->post(route('admin.message-templates.store'), templateData())->assertForbidden();
    $this->delete(route('admin.message-templates.destroy', $template))->assertForbidden();
});

it('shows the messages on the settings page', function () {
    MessageTemplate::query()->create(templateData());

    $this->actingAs(staffWith(Role::Administrator))
        ->get(route('admin.content.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('templates', 1)
            ->where('templates.0.status_label', 'وجود نقص بالمعاملة')
            ->has('placeholders', 5));
});

it('starts with one message for each decision, and never adds them twice', function () {
    $this->seed(MessageTemplateSeeder::class);
    MessageTemplate::query()->first()->delete();
    $this->seed(MessageTemplateSeeder::class);

    expect(MessageTemplate::query()->count())->toBe(4);

    MessageTemplate::query()->delete();
    $this->seed(MessageTemplateSeeder::class);

    expect(MessageTemplate::query()->pluck('status')->map->value->sort()->values()->all())
        ->toBe(['accepted', 'fees_paid', 'rejected', 'requires_correction', 'under_review']);
});
