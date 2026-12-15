<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ContactImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_import_normalises_numbers_and_dedupes(): void
    {
        $w = Workspace::factory()->create(['custom_fields' => [['key' => 'plot_no', 'label' => 'Plot no']]]);
        $u = User::factory()->create(['workspace_id' => $w->id, 'role' => 'admin']);
        Contact::factory()->for($w)->create(['phone' => '+923001234567', 'name' => 'Old name']);

        $csv = "\xEF\xBB\xBFName,Phone,Company,Tags,Opted_in,plot_no\n"
            ."Ali,0300 1234567,Acme,paid;karachi,yes,A-12\n"
            ."Sara,+44 7700 900123,,lead,no,\n"
            ."Bad,12,,,,\n";
        $file = UploadedFile::fake()->createWithContent('clients.csv', $csv);

        $this->actingAs($u)->post(route('contacts.import'), ['file' => $file, 'default_country' => 'PK'])
            ->assertRedirect(route('contacts.index'))
            ->assertSessionHas('status', 'Imported: 1 new, 1 updated.');

        $ali = Contact::where('phone', '+923001234567')->sole();
        $this->assertSame('Ali', $ali->name);
        $this->assertSame(['paid', 'karachi'], $ali->tags);
        $this->assertSame('A-12', $ali->custom_fields['plot_no']);
        $this->assertTrue($ali->hasOptedIn());

        $sara = Contact::where('phone', '+447700900123')->sole();
        $this->assertSame('GB', $sara->country_code);
        $this->assertFalse($sara->hasOptedIn());
    }

    public function test_manual_add_rejects_duplicate_and_invalid_numbers(): void
    {
        $w = Workspace::factory()->create();
        $u = User::factory()->create(['workspace_id' => $w->id]);
        $this->actingAs($u)->post(route('contacts.store'), ['name' => 'A', 'phone' => '+971 50 123 4567'])->assertRedirect();
        $this->actingAs($u)->post(route('contacts.store'), ['name' => 'B', 'phone' => '+971501234567'])->assertSessionHasErrors('phone');
        $this->actingAs($u)->post(route('contacts.store'), ['name' => 'C', 'phone' => 'abc'])->assertSessionHasErrors('phone');
        $this->assertSame(1, Contact::count());
    }
}
