<?php

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;

/**
 * Applications: who sees which, admin management, and the CV derived from the candidate profile.
 */
final class ApplicationTest extends ApiTestCase
{
    public function testACandidateOnlyListsTheirOwnApplications(): void
    {
        $offer = $this->offer($this->company());
        $me = $this->candidate('me@test.local');
        $mine = $this->application($me, $offer);
        $this->application($this->candidate('other@test.local'), $offer);

        $this->assertStatus(200, $this->request('GET', '/api/applications', $me));
        self::assertSame([$mine], array_column($this->json(), 'id'));
    }

    public function testACompanyOnlyListsApplicationsToItsOwnOffers(): void
    {
        $me = $this->company('me@test.local');
        $other = $this->company('other@test.local');
        $candidate = $this->candidate();
        $toMe = $this->application($candidate, $this->offer($me));
        $this->application($candidate, $this->offer($other));

        $this->assertStatus(200, $this->request('GET', '/api/applications', $me));
        self::assertSame([$toMe], array_column($this->json(), 'id'));
    }

    public function testAnAdminListsAllApplications(): void
    {
        $candidate = $this->candidate();
        $this->application($candidate, $this->offer($this->company('a@test.local')));
        $this->application($candidate, $this->offer($this->company('b@test.local')));

        $this->assertStatus(200, $this->request('GET', '/api/applications', $this->admin()));
        self::assertCount(2, $this->json());
    }

    public function testAccountsWithoutProfileListNothing(): void
    {
        $this->application($this->candidate(), $this->offer($this->company()));

        $this->assertStatus(200, $this->request('GET', '/api/applications', $this->userWithoutProfile('c@test.local', 'ROLE_CLIENT')));
        self::assertSame([], $this->json());
        $this->assertStatus(200, $this->request('GET', '/api/applications', $this->userWithoutProfile('e@test.local', 'ROLE_ENTERPRISE')));
        self::assertSame([], $this->json());
    }

    public function testListingNeedsAToken(): void
    {
        $this->assertStatus(401, $this->request('GET', '/api/applications'));
    }

    public function testShowIsLimitedToTheCandidateTheCompanyAndAdmins(): void
    {
        $company = $this->company('owner@test.local');
        $candidate = $this->candidate('me@test.local');
        $id = $this->application($candidate, $this->offer($company));

        $this->assertStatus(200, $this->request('GET', "/api/applications/$id", $candidate));
        $this->assertStatus(200, $this->request('GET', "/api/applications/$id", $company));
        $this->assertStatus(200, $this->request('GET', "/api/applications/$id", $this->admin()));
        $this->assertStatus(403, $this->request('GET', "/api/applications/$id", $this->candidate('other@test.local')));
        $this->assertStatus(403, $this->request('GET', "/api/applications/$id", $this->company('other-company@test.local')));
        $this->assertStatus(401, $this->request('GET', "/api/applications/$id"));
        $this->assertStatus(404, $this->request('GET', '/api/applications/999999', $this->admin()));
    }

    public function testTheResponseDescribesCandidateAndOffer(): void
    {
        $company = $this->company();
        $candidate = $this->candidate('amira@test.local', 'Amira', 'Ben Ali');
        $offer = $this->offer($company, title: 'Backend developer');
        $id = $this->application($candidate, $offer);

        $this->assertStatus(200, $this->request('GET', "/api/applications/$id", $company));
        $data = $this->json();

        self::assertSame('pending', $data['status']);
        self::assertSame($candidate->candidateId, $data['candidateId']);
        self::assertSame('Amira Ben Ali', $data['candidateName']);
        self::assertSame($offer, $data['jobOfferId']);
        self::assertSame('Backend developer', $data['jobOfferTitle']);
    }

    // ------------------------------------------------------------------ CV from the profile

    public function testThereIsNoFreeTextCvPathAnymore(): void
    {
        $company = $this->company();
        $id = $this->application($this->candidate(), $this->offer($company));

        $this->assertStatus(200, $this->request('GET', "/api/applications/$id", $company));
        self::assertArrayNotHasKey('cvPath', $this->json());

        $columns = array_column($this->db()->fetchAllAssociative('PRAGMA table_info(application)'), 'name');
        self::assertNotContains('cv_path', $columns);
    }

    public function testCandidateHasCvFollowsTheProfileCv(): void
    {
        $company = $this->company();
        $candidate = $this->candidate();
        $id = $this->application($candidate, $this->offer($company));

        $this->request('GET', "/api/applications/$id", $company);
        self::assertFalse($this->json()['candidateHasCv']);

        $this->assertStatus(200, $this->upload('/api/candidate-profile/me/cv', $candidate, \App\Tests\Support\FileFixtures::pdf(), 'cv.pdf', 'application/pdf'));

        $this->request('GET', "/api/applications/$id", $company);
        self::assertTrue($this->json()['candidateHasCv']);

        // ...and the company can fetch it through the candidate profile.
        $this->assertStatus(200, $this->request('GET', '/api/candidate-profile/'.$this->json()['candidateId'].'/cv', $company));
    }

    // ------------------------------------------------------------------ admin management

    public function testAnAdminCreatesAnApplication(): void
    {
        $candidate = $this->candidate();
        $offer = $this->offer($this->company());

        $this->assertStatus(201, $this->request('POST', '/api/applications', $this->admin(), [
            'candidateId' => $candidate->candidateId,
            'jobOfferId' => $offer,
            'status' => 'pending',
            'appliedAt' => '2026-12-01T10:00:00+00:00',
        ]));
        self::assertSame(1, $this->rowCount('application', 'candidate_id = ? AND job_offer_id = ?', [$candidate->candidateId, $offer]));
    }

    public function testAdminCreateValidatesReferences(): void
    {
        $offer = $this->offer($this->company());

        $this->assertValidationError('candidateId', $this->request('POST', '/api/applications', $this->admin(), ['candidateId' => 999999, 'jobOfferId' => $offer]));
        $this->assertValidationError('candidateId', $this->request('POST', '/api/applications', $this->admin(), ['jobOfferId' => $offer]));
        self::assertSame(0, $this->rowCount('application'));
    }

    public function testAnAdminChangesTheStatus(): void
    {
        $id = $this->application($this->candidate(), $this->offer($this->company()));

        $this->assertStatus(200, $this->request('PATCH', "/api/applications/$id", $this->admin(), ['status' => 'accepted']));
        self::assertSame('accepted', $this->value('SELECT status FROM application WHERE id = ?', [$id]));
    }

    public function testAdminPatchIgnoresTheRemovedCvPathField(): void
    {
        $id = $this->application($this->candidate(), $this->offer($this->company()));

        $this->assertStatus(200, $this->request('PATCH', "/api/applications/$id", $this->admin(), ['cvPath' => '../../etc/passwd']));
        self::assertStringNotContainsString('cvPath', (string) $this->client->getResponse()->getContent());
    }

    public function testOnlyAdminsCanCreateUpdateOrDelete(): void
    {
        $company = $this->company();
        $candidate = $this->candidate();
        $offer = $this->offer($company);
        $id = $this->application($candidate, $offer);

        foreach ([$candidate, $company] as $actor) {
            $this->assertStatus(403, $this->request('POST', '/api/applications', $actor, ['candidateId' => $candidate->candidateId, 'jobOfferId' => $offer]));
            $this->assertStatus(403, $this->request('PATCH', "/api/applications/$id", $actor, ['status' => 'accepted']));
            $this->assertStatus(403, $this->request('DELETE', "/api/applications/$id", $actor));
        }
        $this->assertStatus(401, $this->request('DELETE', "/api/applications/$id"));

        self::assertSame('pending', $this->value('SELECT status FROM application WHERE id = ?', [$id]));
        self::assertSame(1, $this->rowCount('application'));
    }

    public function testAnAdminDeletesAnApplication(): void
    {
        $id = $this->application($this->candidate(), $this->offer($this->company()));

        $this->assertStatus(204, $this->request('DELETE', "/api/applications/$id", $this->admin()));
        self::assertSame(0, $this->rowCount('application'));
    }
}
