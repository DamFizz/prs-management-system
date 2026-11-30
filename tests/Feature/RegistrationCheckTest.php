<?php

namespace Tests\Feature;

use Tests\TestCase;

class RegistrationCheckTest extends TestCase
{
    public function test_checker_lists_who_has_not_registered(): void
    {
        $this->makeUser('facilitator', [], ['name' => 'Ahmad Faizal Zakri bin Osman']);
        $this->makeUser('facilitator', [], ['name' => 'Azri Iqbal Haikal']);
        $mt = $this->makeUser('mt');

        $list = "TAHUN 2 SVM\n1. AHMAD FAIZAL ZAKRI : RM20 ✅\n2. IQBAL AZRI HAIKAL\n3. SITI AMINAH\n\nTAHUN 1 DVM\n1. ZARA AMANI BINTI";

        $this->actingAs($mt)->get(route('members.check'))->assertOk();
        $response = $this->actingAs($mt)->post(route('members.check.run'), ['text' => $list])->assertOk();

        $result = $response->viewData('result');
        $this->assertSame(['Ahmad Faizal Zakri'], array_column($result['registered'], 'name'));
        $this->assertSame(['Iqbal Azri Haikal'], array_column($result['maybe'], 'name'));
        $this->assertSame(['Siti Aminah', 'Zara Amani'], array_column($result['missing'], 'name'));
        $response->assertSee("TAHUN 2 SVM\n1. SITI AMINAH", false);
    }

    public function test_plain_one_name_per_line_works_and_facilitators_cannot_use_it(): void
    {
        $this->makeUser('facilitator', [], ['name' => 'Siti Aminah']);

        $result = $this->actingAs($this->makeUser('teacher'))->post(route('members.check.run'), ['text' => "Siti Aminah\nAli Bin Abu"])->viewData('result');
        $this->assertCount(1, $result['registered']);
        $this->assertSame(['Ali Bin Abu'], array_column($result['missing'], 'name'));

        $this->actingAs($this->makeUser('facilitator'))->get(route('members.check'))->assertForbidden();
    }

    public function test_names_match_regardless_of_case_short_forms_and_spelling(): void
    {
        $this->makeUser('facilitator', [], ['name' => 'MUHAMMAD FIRDAUS FARHAN BIN MOHD RIDZUAN']);
        $this->makeUser('facilitator', [], ['name' => 'NUR ALIYA SAFIYA BINTI ABDUL RAHIM']);
        $this->makeUser('facilitator', [], ['name' => 'MUHAMAD HAKIM ZAFRAN BIN MUHAMAD ZAINAL']);
        $this->makeUser('facilitator', [], ['name' => 'muhammad danish bin ali']);
        $this->makeUser('facilitator', [], ['name' => 'Muhammad Danish Hakimi']);

        $list = '1. firdaus farhan
2. noor aliya safiya
3. Mohd Hakim Zafran
4. MUHAMMAD DANISH';
        $result = $this->actingAs($this->makeUser('mt'))->post(route('members.check.run'), ['text' => $list])->viewData('result');

        $this->assertSame(['Firdaus Farhan', 'Noor Aliya Safiya', 'Mohd Hakim Zafran'], array_column($result['registered'], 'name'));
        // Two accounts fit "Muhammad Danish", so a person has to decide.
        $this->assertSame(['Muhammad Danish'], array_column($result['maybe'], 'name'));
    }
}
