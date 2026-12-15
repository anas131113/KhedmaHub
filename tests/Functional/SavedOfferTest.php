<?php

namespace App\Tests\Functional;

use App\Entity\JobOffer;
use App\Tests\Support\ApiTestCase;

/**
 * Saved offers: candidates bookmark approved offers for themselves only.
 */
final class SavedOfferTest extends ApiTestCase
{
    public function testACandidateSavesAnApprovedOfferForThemselves(): void
    {
        $me = $this->candidate('me@test.local');
        $other = $this->candidate('other@test.local');
        $offer = $this->offer($this->company(), title: 'Backend developer');

        // The candidate in the body is ignored: it is always the logged-in user.
        $this->assertStatus(201, $this->request('POST', '/api/saved-offers', $me, ['jobOfferId' => $offer, 'candidateId' => $other->candidateId]));
        $data = $this->json();

        self::assertSame($me->candidateId, $data['candidateId']);
        self::assertSame('Backend developer', $data['jobOfferTitle']);
        self::assertSame(1, $this->rowCount('saved_offer', 'candidate_id = ?', [$me->candidateId]));
        self::assertSame(0, $this->rowCount('saved_offer', 'candidate_id = ?', [$other->candidateId]));
    }

    public function testOnlyApprovedOffersCanBeSaved(): void
    {
        $company = $this->company();
        $me = $this->candidate();

        $this->assertStatus(409, $this->request('POST', '/api/saved-offers', $me, ['jobOfferId' => $this->offer($company, JobOffer::STATUS_PENDING)]));
        $this->assertStatus(409, $this->request('POST', '/api/saved-offers', $me, ['jobOfferId' => $this->offer($company, JobOffer::STATUS_REJECTED)]));
        self::assertSame(0, $this->rowCount('saved_offer'));
    }

    public function testAnOfferCannotBeSavedTwice(): void
    {
        $me = $this->candidate();
        $offer = $this->offer($this->company());
        $this->request('POST', '/api/saved-offers', $me, ['jobOfferId' => $offer]);

        $this->assertStatus(409, $this->request('POST', '/api/saved-offers', $me, ['jobOfferId' => $offer]));
        self::assertSame(1, $this->rowCount('saved_offer'));
    }

    public function testSavingValidatesTheOffer(): void
    {
        $me = $this->candidate();

        $this->assertValidationError('jobOfferId', $this->request('POST', '/api/saved-offers', $me, ['jobOfferId' => 999999]));
        $this->assertValidationError('jobOfferId', $this->request('POST', '/api/saved-offers', $me, []));
    }

    public function testOnlyCandidatesAndAdminsCanSave(): void
    {
        $offer = $this->offer($this->company('owner@test.local'));

        $this->assertStatus(403, $this->request('POST', '/api/saved-offers', $this->company('other@test.local'), ['jobOfferId' => $offer]));
        $this->assertStatus(401, $this->request('POST', '/api/saved-offers', null, ['jobOfferId' => $offer]));
        $this->assertStatus(403, $this->request('POST', '/api/saved-offers', $this->userWithoutProfile('np@test.local', 'ROLE_CLIENT'), ['jobOfferId' => $offer]));
        self::assertSame(0, $this->rowCount('saved_offer'));
    }

    public function testCandidatesOnlyListTheirOwnSavedOffers(): void
    {
        $me = $this->candidate('me@test.local');
        $offer = $this->offer($this->company());
        $mine = $this->savedOffer($me, $offer);
        $this->savedOffer($this->candidate('other@test.local'), $offer);

        $this->assertStatus(200, $this->request('GET', '/api/saved-offers', $me));
        self::assertSame([$mine], array_column($this->json(), 'id'));

        $this->assertStatus(200, $this->request('GET', '/api/saved-offers', $this->admin()));
        self::assertCount(2, $this->json());

        $this->assertStatus(403, $this->request('GET', '/api/saved-offers', $this->company('c@test.local')));
        $this->assertStatus(401, $this->request('GET', '/api/saved-offers'));
    }

    public function testShowIsLimitedToTheOwnerAndAdmins(): void
    {
        $me = $this->candidate('me@test.local');
        $id = $this->savedOffer($me, $this->offer($this->company()));

        $this->assertStatus(200, $this->request('GET', "/api/saved-offers/$id", $me));
        $this->assertStatus(200, $this->request('GET', "/api/saved-offers/$id", $this->admin()));
        $this->assertStatus(403, $this->request('GET', "/api/saved-offers/$id", $this->candidate('other@test.local')));
    }

    public function testACandidateDeletesTheirOwnSavedOfferOnly(): void
    {
        $me = $this->candidate('me@test.local');
        $offer = $this->offer($this->company());
        $mine = $this->savedOffer($me, $offer);
        $theirs = $this->savedOffer($this->candidate('other@test.local'), $offer);

        $this->assertStatus(403, $this->request('DELETE', "/api/saved-offers/$theirs", $me));
        $this->assertStatus(204, $this->request('DELETE', "/api/saved-offers/$mine", $me));

        self::assertSame([$theirs], array_map('intval', $this->db()->fetchFirstColumn('SELECT id FROM saved_offer')));
    }

    public function testAnAdminDeletesAnySavedOffer(): void
    {
        $id = $this->savedOffer($this->candidate(), $this->offer($this->company()));

        $this->assertStatus(204, $this->request('DELETE', "/api/saved-offers/$id", $this->admin()));
        self::assertSame(0, $this->rowCount('saved_offer'));
    }

    public function testOnlyAdminsCanEditASavedOffer(): void
    {
        $me = $this->candidate();
        $id = $this->savedOffer($me, $this->offer($this->company()));

        $this->assertStatus(403, $this->request('PATCH', "/api/saved-offers/$id", $me, ['jobOfferId' => $this->offer($this->company('x@test.local'))]));
    }
}
