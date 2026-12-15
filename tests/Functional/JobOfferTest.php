<?php

namespace App\Tests\Functional;

use App\Entity\JobOffer;
use App\Tests\Support\ApiTestCase;

/**
 * Job offers: visibility, CRUD with ownership, re-review on edit, apply/approve/reject,
 * and the deletion rules (saved offers cascade, applications block).
 */
final class JobOfferTest extends ApiTestCase
{
    private const VALID = ['title' => 'PHP developer', 'description' => 'Symfony APIs', 'location' => 'Sfax', 'contractType' => 'CDI', 'salary' => '2500'];

    /**
     * @return list<string>
     */
    private function listedTitles(?\App\Tests\Support\Actor $as = null): array
    {
        $this->assertStatus(200, $this->request('GET', '/api/job-offers', $as));

        return array_column($this->json(), 'title');
    }

    // ------------------------------------------------------------------ visibility

    public function testAnonymousVisitorsOnlySeeApprovedOffers(): void
    {
        $company = $this->company();
        $this->offer($company, JobOffer::STATUS_APPROVED, 'Approved');
        $this->offer($company, JobOffer::STATUS_PENDING, 'Pending');
        $this->offer($company, JobOffer::STATUS_REJECTED, 'Rejected');

        self::assertSame(['Approved'], $this->listedTitles());
    }

    public function testCandidatesOnlySeeApprovedOffers(): void
    {
        $company = $this->company();
        $this->offer($company, JobOffer::STATUS_APPROVED, 'Approved');
        $this->offer($company, JobOffer::STATUS_PENDING, 'Pending');

        self::assertSame(['Approved'], $this->listedTitles($this->candidate()));
    }

    public function testACompanySeesAllItsOwnOffersButOnlyOthersApprovedOnes(): void
    {
        $mine = $this->company('mine@test.local');
        $other = $this->company('other@test.local');
        $this->offer($mine, JobOffer::STATUS_PENDING, 'My pending');
        $this->offer($mine, JobOffer::STATUS_REJECTED, 'My rejected');
        $this->offer($other, JobOffer::STATUS_APPROVED, 'Their approved');
        $this->offer($other, JobOffer::STATUS_PENDING, 'Their pending');

        $titles = $this->listedTitles($mine);
        sort($titles);
        self::assertSame(['My pending', 'My rejected', 'Their approved'], $titles);
    }

    public function testAdminsSeeEveryOffer(): void
    {
        $company = $this->company();
        $this->offer($company, JobOffer::STATUS_APPROVED);
        $this->offer($company, JobOffer::STATUS_PENDING);
        $this->offer($company, JobOffer::STATUS_REJECTED);

        self::assertCount(3, $this->listedTitles($this->admin()));
    }

    public function testAnApprovedOfferIsPublic(): void
    {
        $id = $this->offer($this->company(), JobOffer::STATUS_APPROVED, 'Public one');

        $this->assertStatus(200, $this->request('GET', "/api/job-offers/$id"));
        self::assertSame('Public one', $this->json()['title']);
    }

    public function testAnUnapprovedOfferIsHiddenAs404FromEveryoneButItsCompanyAndAdmins(): void
    {
        $owner = $this->company('owner@test.local');
        $id = $this->offer($owner, JobOffer::STATUS_PENDING);

        $this->assertStatus(404, $this->request('GET', "/api/job-offers/$id"));
        $this->assertStatus(404, $this->request('GET', "/api/job-offers/$id", $this->candidate()));
        $this->assertStatus(404, $this->request('GET', "/api/job-offers/$id", $this->company('other@test.local')));
        $this->assertStatus(200, $this->request('GET', "/api/job-offers/$id", $owner));
        $this->assertStatus(200, $this->request('GET', "/api/job-offers/$id", $this->admin()));
    }

    public function testUnknownOfferIs404(): void
    {
        $this->assertStatus(404, $this->request('GET', '/api/job-offers/999999'));
    }

    // ------------------------------------------------------------------ create

    public function testACompanyCreatesAPendingOfferForItself(): void
    {
        $company = $this->company();

        $this->assertStatus(201, $this->request('POST', '/api/job-offers', $company, self::VALID));
        $offer = $this->json();

        self::assertSame('pending', $offer['status']);
        self::assertSame($company->companyId, $offer['companyId']);
        self::assertSame('PHP developer', $offer['title']);
    }

    public function testCompanyStatusAndDateCannotBeSetByTheClient(): void
    {
        $company = $this->company('mine@test.local');
        $other = $this->company('other@test.local');

        $this->request('POST', '/api/job-offers', $company, self::VALID + [
            'status' => 'approved',
            'companyId' => $other->companyId,
            'createdAt' => '2000-01-01T00:00:00+00:00',
        ]);
        $this->assertStatus(201);
        $id = $this->json()['id'];

        self::assertSame('pending', $this->value('SELECT status FROM job_offer WHERE id = ?', [$id]));
        self::assertSame($company->companyId, (int) $this->value('SELECT company_id FROM job_offer WHERE id = ?', [$id]));
        self::assertStringNotContainsString('2000-01-01', (string) $this->value('SELECT created_at FROM job_offer WHERE id = ?', [$id]));
    }

    public function testOnlyCompaniesCanCreateOffers(): void
    {
        $this->assertStatus(403, $this->request('POST', '/api/job-offers', $this->candidate(), self::VALID));
        $this->assertStatus(403, $this->request('POST', '/api/job-offers', $this->admin(), self::VALID));
        $this->assertStatus(401, $this->request('POST', '/api/job-offers', null, self::VALID));
        self::assertSame(0, $this->rowCount('job_offer'));
    }

    public function testACompanyAccountWithoutProfileCannotCreateOffers(): void
    {
        $this->assertStatus(403, $this->request('POST', '/api/job-offers', $this->userWithoutProfile('noprofile@test.local', 'ROLE_ENTERPRISE'), self::VALID));
    }

    public function testInvalidOffersAreRejected(): void
    {
        $company = $this->company();

        $this->assertValidationError('title', $this->request('POST', '/api/job-offers', $company, ['title' => ''] + self::VALID));
        $this->assertValidationError('description', $this->request('POST', '/api/job-offers', $company, ['description' => ''] + self::VALID));
        $this->assertValidationError('title', $this->request('POST', '/api/job-offers', $company, ['title' => str_repeat('a', 256)] + self::VALID));
        $this->assertValidationError('categoryId', $this->request('POST', '/api/job-offers', $company, ['categoryId' => 999999] + self::VALID));
        self::assertSame(0, $this->rowCount('job_offer'));
    }

    // ------------------------------------------------------------------ update

    public function testEditingAnApprovedOfferSendsItBackToReview(): void
    {
        $company = $this->company();
        $id = $this->offer($company, JobOffer::STATUS_APPROVED);

        $this->assertStatus(200, $this->request('PATCH', "/api/job-offers/$id", $company, ['title' => 'Edited']));

        self::assertSame('pending', $this->json()['status']);
        self::assertSame('Edited', $this->value('SELECT title FROM job_offer WHERE id = ?', [$id]));
    }

    public function testEditingAPendingOfferKeepsItPending(): void
    {
        $company = $this->company();
        $id = $this->offer($company, JobOffer::STATUS_PENDING);

        $this->assertStatus(200, $this->request('PATCH', "/api/job-offers/$id", $company, ['title' => 'Edited']));
        self::assertSame('pending', $this->json()['status']);
    }

    public function testACompanyCannotApproveItsOwnOfferThroughAnEdit(): void
    {
        $company = $this->company();
        $id = $this->offer($company, JobOffer::STATUS_PENDING);

        $this->request('PATCH', "/api/job-offers/$id", $company, ['status' => 'approved']);

        self::assertSame('pending', $this->value('SELECT status FROM job_offer WHERE id = ?', [$id]));
    }

    public function testOnlyTheOwnerCanEditAnOffer(): void
    {
        $id = $this->offer($this->company('owner@test.local'), JobOffer::STATUS_APPROVED, 'Original');

        $this->assertStatus(403, $this->request('PATCH', "/api/job-offers/$id", $this->company('other@test.local'), ['title' => 'Hijacked']));
        $this->assertStatus(403, $this->request('PATCH', "/api/job-offers/$id", $this->candidate(), ['title' => 'Hijacked']));
        $this->assertStatus(401, $this->request('PATCH', "/api/job-offers/$id", null, ['title' => 'Hijacked']));

        self::assertSame('Original', $this->value('SELECT title FROM job_offer WHERE id = ?', [$id]));
        self::assertSame('approved', $this->value('SELECT status FROM job_offer WHERE id = ?', [$id]));
    }

    public function testCategoryAndSkillsAreSetByIdAndTheCategoryCanBeCleared(): void
    {
        $admin = $this->admin();
        $this->request('POST', '/api/categories', $admin, ['name' => 'IT']);
        $category = $this->json()['id'];
        $this->request('POST', '/api/skills', $admin, ['name' => 'PHP']);
        $skill = $this->json()['id'];
        $company = $this->company();

        $this->assertStatus(201, $this->request('POST', '/api/job-offers', $company, self::VALID + ['categoryId' => $category, 'skillIds' => [$skill]]));
        $offer = $this->json();
        self::assertSame($category, $offer['categoryId']);
        self::assertSame([$skill], $offer['skillIds']);

        $this->assertStatus(200, $this->request('PATCH', "/api/job-offers/{$offer['id']}", $company, ['categoryId' => null]));
        self::assertNull($this->json()['categoryId']);
    }

    public function testInvalidEditIsRejected(): void
    {
        $company = $this->company();
        $id = $this->offer($company, JobOffer::STATUS_APPROVED, 'Original');

        $this->assertValidationError('title', $this->request('PATCH', "/api/job-offers/$id", $company, ['title' => '']));
    }

    // ------------------------------------------------------------------ delete

    public function testOwnerDeletesAnOfferWithoutDependencies(): void
    {
        $company = $this->company();
        $id = $this->offer($company);

        $this->assertStatus(204, $this->request('DELETE', "/api/job-offers/$id", $company));
        self::assertSame(0, $this->rowCount('job_offer'));
    }

    public function testDeletingAnOfferAlsoDeletesItsSavedOffers(): void
    {
        $company = $this->company();
        $id = $this->offer($company);
        $this->savedOffer($this->candidate('a@test.local'), $id);
        $this->savedOffer($this->candidate('b@test.local'), $id);
        $keptOffer = $this->offer($company, title: 'Kept');
        $this->savedOffer($this->candidate('c@test.local'), $keptOffer);

        $this->assertStatus(204, $this->request('DELETE', "/api/job-offers/$id", $company));

        self::assertSame(0, $this->rowCount('job_offer', 'id = ?', [$id]));
        self::assertSame(0, $this->rowCount('saved_offer', 'job_offer_id = ?', [$id]));
        self::assertSame(1, $this->rowCount('saved_offer'), 'Saved offers of other job offers are kept');
    }

    public function testAnOfferWithApplicationsCannotBeDeleted(): void
    {
        $company = $this->company();
        $id = $this->offer($company);
        $this->application($this->candidate(), $id);
        $this->savedOffer($this->candidate('saver@test.local'), $id);

        $this->assertStatus(409, $this->request('DELETE', "/api/job-offers/$id", $company));
        self::assertStringContainsString('has applications', $this->json()['message']);

        self::assertSame(1, $this->rowCount('job_offer', 'id = ?', [$id]));
        self::assertSame(1, $this->rowCount('application'));
        self::assertSame(1, $this->rowCount('saved_offer'), 'Nothing is deleted when the deletion is refused');
    }

    public function testOnlyTheOwnerCanDeleteAnOffer(): void
    {
        $id = $this->offer($this->company('owner@test.local'));

        $this->assertStatus(403, $this->request('DELETE', "/api/job-offers/$id", $this->company('other@test.local')));
        $this->assertStatus(403, $this->request('DELETE', "/api/job-offers/$id", $this->candidate()));
        $this->assertStatus(403, $this->request('DELETE', "/api/job-offers/$id", $this->admin()));
        $this->assertStatus(401, $this->request('DELETE', "/api/job-offers/$id"));

        self::assertSame(1, $this->rowCount('job_offer'));
    }

    // ------------------------------------------------------------------ apply

    public function testACandidateAppliesToAnApprovedOfferAndTheCompanyIsNotified(): void
    {
        $company = $this->company();
        $id = $this->offer($company, JobOffer::STATUS_APPROVED, 'Backend developer');
        $candidate = $this->candidate('amira@test.local', 'Amira', 'Ben Ali');

        $this->assertStatus(201, $this->request('POST', "/api/job-offers/$id/apply", $candidate));
        $application = $this->json()['application'];

        self::assertSame('pending', $application['status']);
        self::assertSame($candidate->candidateId, $application['candidateId']);
        self::assertSame($id, $application['jobOfferId']);
        self::assertSame(1, $this->rowCount('notification', 'user_id = ?', [$company->userId]));
        self::assertSame(
            'Amira Ben Ali applied to your offer "Backend developer".',
            $this->value('SELECT message FROM notification WHERE user_id = ?', [$company->userId]),
        );
    }

    public function testApplyingTwiceIsRejected(): void
    {
        $id = $this->offer($this->company());
        $candidate = $this->candidate();
        $this->request('POST', "/api/job-offers/$id/apply", $candidate);

        $this->assertStatus(409, $this->request('POST', "/api/job-offers/$id/apply", $candidate));
        self::assertSame(1, $this->rowCount('application'));
    }

    public function testApplyingToAnUnapprovedOfferIsRejected(): void
    {
        $company = $this->company();
        $pending = $this->offer($company, JobOffer::STATUS_PENDING);
        $rejected = $this->offer($company, JobOffer::STATUS_REJECTED);
        $candidate = $this->candidate();

        $this->assertStatus(409, $this->request('POST', "/api/job-offers/$pending/apply", $candidate));
        $this->assertStatus(409, $this->request('POST', "/api/job-offers/$rejected/apply", $candidate));
        self::assertSame(0, $this->rowCount('application'));
        self::assertSame(0, $this->rowCount('notification'));
    }

    public function testOnlyCandidatesCanApply(): void
    {
        $id = $this->offer($this->company('owner@test.local'));

        $this->assertStatus(403, $this->request('POST', "/api/job-offers/$id/apply", $this->company('other@test.local')));
        $this->assertStatus(403, $this->request('POST', "/api/job-offers/$id/apply", $this->admin()));
        $this->assertStatus(401, $this->request('POST', "/api/job-offers/$id/apply"));
        self::assertSame(0, $this->rowCount('application'));
    }

    public function testACandidateAccountWithoutProfileCannotApply(): void
    {
        $id = $this->offer($this->company());

        $this->assertStatus(400, $this->request('POST', "/api/job-offers/$id/apply", $this->userWithoutProfile('noprofile@test.local', 'ROLE_CLIENT')));
        self::assertSame(0, $this->rowCount('application'));
    }

    // ------------------------------------------------------------------ approve / reject

    public function testAnAdminApprovesAnOfferAndTheCompanyIsNotified(): void
    {
        $company = $this->company();
        $id = $this->offer($company, JobOffer::STATUS_PENDING, 'Backend developer');

        $this->assertStatus(200, $this->request('POST', "/api/job-offers/$id/approve", $this->admin()));

        self::assertSame('approved', $this->value('SELECT status FROM job_offer WHERE id = ?', [$id]));
        self::assertSame('Your job offer "Backend developer" was approved.', $this->value('SELECT message FROM notification WHERE user_id = ?', [$company->userId]));
    }

    public function testAnAdminRejectsAnOfferAndTheCompanyIsNotified(): void
    {
        $company = $this->company();
        $id = $this->offer($company, JobOffer::STATUS_PENDING, 'Backend developer');

        $this->assertStatus(200, $this->request('POST', "/api/job-offers/$id/reject", $this->admin()));

        self::assertSame('rejected', $this->value('SELECT status FROM job_offer WHERE id = ?', [$id]));
        self::assertSame('Your job offer "Backend developer" was rejected.', $this->value('SELECT message FROM notification WHERE user_id = ?', [$company->userId]));
    }

    public function testOnlyAdminsCanApproveOrReject(): void
    {
        $company = $this->company();
        $id = $this->offer($company, JobOffer::STATUS_PENDING);

        foreach (['approve', 'reject'] as $action) {
            $this->assertStatus(403, $this->request('POST', "/api/job-offers/$id/$action", $company));
            $this->assertStatus(403, $this->request('POST', "/api/job-offers/$id/$action", $this->candidate("c-$action@test.local")));
            $this->assertStatus(401, $this->request('POST', "/api/job-offers/$id/$action"));
        }

        self::assertSame('pending', $this->value('SELECT status FROM job_offer WHERE id = ?', [$id]));
        self::assertSame(0, $this->rowCount('notification'));
    }

    public function testApprovingAnUnknownOfferIs404(): void
    {
        $this->assertStatus(404, $this->request('POST', '/api/job-offers/999999/approve', $this->admin()));
    }
}
