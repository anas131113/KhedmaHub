<?php

namespace App\Tests\Functional;

use App\Tests\Support\Actor;
use App\Tests\Support\ApiTestCase;

/**
 * Conversations and messages: company-initiated conversations (only with applicants, one per
 * pair), participants-only reads and replies, admin management.
 */
final class ConversationMessageTest extends ApiTestCase
{
    /**
     * @return array{Actor, Actor} a company and a candidate who applied to one of its offers
     */
    private function companyWithApplicant(): array
    {
        $company = $this->company('company@test.local');
        $candidate = $this->candidate('applicant@test.local');
        $this->application($candidate, $this->offer($company));

        return [$company, $candidate];
    }

    // ------------------------------------------------------------------ starting a conversation

    public function testACompanyStartsAConversationWithAnApplicant(): void
    {
        [$company, $candidate] = $this->companyWithApplicant();

        $this->assertStatus(201, $this->request('POST', '/api/conversations', $company, ['candidateId' => $candidate->candidateId]));
        $data = $this->json();

        self::assertSame($candidate->candidateId, $data['candidateId']);
        self::assertSame($company->companyId, $data['companyId']);
        self::assertSame(1, $this->rowCount('conversation'));
    }

    public function testStartingItAgainReturnsTheExistingConversation(): void
    {
        [$company, $candidate] = $this->companyWithApplicant();
        $this->request('POST', '/api/conversations', $company, ['candidateId' => $candidate->candidateId]);
        $first = $this->json()['id'];

        $this->assertStatus(200, $this->request('POST', '/api/conversations', $company, ['candidateId' => $candidate->candidateId]));

        self::assertSame($first, $this->json()['id']);
        self::assertSame(1, $this->rowCount('conversation'));
    }

    public function testACompanyCannotContactACandidateWhoNeverApplied(): void
    {
        [$company] = $this->companyWithApplicant();
        $stranger = $this->candidate('stranger@test.local');

        $this->assertStatus(403, $this->request('POST', '/api/conversations', $company, ['candidateId' => $stranger->candidateId]));
        self::assertSame(0, $this->rowCount('conversation'));
    }

    public function testApplyingToAnotherCompanyDoesNotCount(): void
    {
        [, $candidate] = $this->companyWithApplicant();
        $otherCompany = $this->company('other@test.local');

        $this->assertStatus(403, $this->request('POST', '/api/conversations', $otherCompany, ['candidateId' => $candidate->candidateId]));
        self::assertSame(0, $this->rowCount('conversation'));
    }

    public function testTheCompanyInTheBodyIsIgnored(): void
    {
        [$company, $candidate] = $this->companyWithApplicant();
        $otherCompany = $this->company('other@test.local');
        $stranger = $this->candidate('stranger@test.local');

        // Cannot borrow another company's identity to reach a non-applicant...
        $this->assertStatus(403, $this->request('POST', '/api/conversations', $company, ['candidateId' => $stranger->candidateId, 'companyId' => $otherCompany->companyId]));

        // ...and a conversation is always created as the logged-in company.
        $this->assertStatus(201, $this->request('POST', '/api/conversations', $company, ['candidateId' => $candidate->candidateId, 'companyId' => $otherCompany->companyId]));
        self::assertSame($company->companyId, (int) $this->value('SELECT company_id FROM conversation'));
    }

    public function testACandidateIdIsRequired(): void
    {
        [$company] = $this->companyWithApplicant();

        $this->assertValidationError('candidateId', $this->request('POST', '/api/conversations', $company, []));
        $this->assertValidationError('candidateId', $this->request('POST', '/api/conversations', $company, ['candidateId' => 999999]));
    }

    public function testCandidatesCannotStartConversations(): void
    {
        [, $candidate] = $this->companyWithApplicant();

        $this->assertStatus(403, $this->request('POST', '/api/conversations', $candidate, ['candidateId' => $candidate->candidateId]));
        $this->assertStatus(401, $this->request('POST', '/api/conversations', null, ['candidateId' => $candidate->candidateId]));
        self::assertSame(0, $this->rowCount('conversation'));
    }

    public function testAnAdminCreatesAnyConversation(): void
    {
        $company = $this->company();
        $stranger = $this->candidate('stranger@test.local');

        $this->assertStatus(201, $this->request('POST', '/api/conversations', $this->admin(), [
            'candidateId' => $stranger->candidateId,
            'companyId' => $company->companyId,
            'createdAt' => '2026-12-15T10:00:00+00:00',
        ]));
        self::assertSame($company->companyId, (int) $this->value('SELECT company_id FROM conversation'));
    }

    // ------------------------------------------------------------------ reading conversations

    public function testParticipantsOnlyListTheirOwnConversations(): void
    {
        [$company, $candidate] = $this->companyWithApplicant();
        $mine = $this->conversation($candidate, $company);
        $this->conversation($this->candidate('other@test.local'), $this->company('other-company@test.local'));

        foreach ([$company, $candidate] as $participant) {
            $this->assertStatus(200, $this->request('GET', '/api/conversations', $participant));
            self::assertSame([$mine], array_column($this->json(), 'id'));
        }

        $this->assertStatus(200, $this->request('GET', '/api/conversations', $this->candidate('outsider@test.local')));
        self::assertSame([], $this->json());

        $this->assertStatus(200, $this->request('GET', '/api/conversations', $this->admin()));
        self::assertCount(2, $this->json());
    }

    public function testShowIsLimitedToParticipantsAndAdmins(): void
    {
        [$company, $candidate] = $this->companyWithApplicant();
        $id = $this->conversation($candidate, $company);

        $this->assertStatus(200, $this->request('GET', "/api/conversations/$id", $candidate));
        $this->assertStatus(200, $this->request('GET', "/api/conversations/$id", $company));
        $this->assertStatus(200, $this->request('GET', "/api/conversations/$id", $this->admin()));
        $this->assertStatus(403, $this->request('GET', "/api/conversations/$id", $this->candidate('outsider@test.local')));
        $this->assertStatus(403, $this->request('GET', "/api/conversations/$id", $this->company('other@test.local')));
        $this->assertStatus(401, $this->request('GET', "/api/conversations/$id"));
    }

    public function testOnlyAdminsEditOrDeleteConversations(): void
    {
        [$company, $candidate] = $this->companyWithApplicant();
        $id = $this->conversation($candidate, $company);

        $this->assertStatus(403, $this->request('PATCH', "/api/conversations/$id", $company, ['candidateId' => $candidate->candidateId]));
        $this->assertStatus(403, $this->request('DELETE', "/api/conversations/$id", $candidate));
        self::assertSame(1, $this->rowCount('conversation'));

        $this->assertStatus(204, $this->request('DELETE', "/api/conversations/$id", $this->admin()));
        self::assertSame(0, $this->rowCount('conversation'));
    }

    // ------------------------------------------------------------------ messages

    public function testBothParticipantsCanReply(): void
    {
        [$company, $candidate] = $this->companyWithApplicant();
        $id = $this->conversation($candidate, $company);

        $this->assertStatus(201, $this->request('POST', '/api/messages', $candidate, ['conversationId' => $id, 'content' => 'Hello from candidate']));
        self::assertSame($candidate->userId, $this->json()['senderId']);
        $this->assertStatus(201, $this->request('POST', '/api/messages', $company, ['conversationId' => $id, 'content' => 'Hello from company']));
        self::assertSame($company->userId, $this->json()['senderId']);

        self::assertSame(2, $this->rowCount('message', 'conversation_id = ?', [$id]));
    }

    public function testOutsidersCannotPostInAConversation(): void
    {
        [$company, $candidate] = $this->companyWithApplicant();
        $id = $this->conversation($candidate, $company);

        $this->assertStatus(403, $this->request('POST', '/api/messages', $this->candidate('outsider@test.local'), ['conversationId' => $id, 'content' => 'intrusion']));
        $this->assertStatus(403, $this->request('POST', '/api/messages', $this->company('other@test.local'), ['conversationId' => $id, 'content' => 'intrusion']));
        $this->assertStatus(401, $this->request('POST', '/api/messages', null, ['conversationId' => $id, 'content' => 'intrusion']));
        self::assertSame(0, $this->rowCount('message'));
    }

    public function testTheSenderIsAlwaysTheLoggedInUser(): void
    {
        [$company, $candidate] = $this->companyWithApplicant();
        $id = $this->conversation($candidate, $company);

        $this->request('POST', '/api/messages', $candidate, ['conversationId' => $id, 'content' => 'Spoofed?', 'senderId' => $company->userId]);
        $this->assertStatus(201);

        self::assertSame($candidate->userId, (int) $this->value('SELECT sender_id FROM message'));
    }

    public function testMessagesAreValidated(): void
    {
        [$company, $candidate] = $this->companyWithApplicant();
        $id = $this->conversation($candidate, $company);

        $this->assertValidationError('content', $this->request('POST', '/api/messages', $candidate, ['conversationId' => $id, 'content' => '']));
        $this->assertValidationError('conversationId', $this->request('POST', '/api/messages', $candidate, ['conversationId' => 999999, 'content' => 'x']));
        self::assertSame(0, $this->rowCount('message'));
    }

    public function testParticipantsOnlyReadTheirOwnMessages(): void
    {
        [$company, $candidate] = $this->companyWithApplicant();
        $mine = $this->message($this->conversation($candidate, $company), $candidate, 'Ours');
        $otherCandidate = $this->candidate('other@test.local');
        $theirs = $this->message($this->conversation($otherCandidate, $this->company('other-company@test.local')), $otherCandidate, 'Theirs');

        $this->assertStatus(200, $this->request('GET', '/api/messages', $company));
        self::assertSame([$mine], array_column($this->json(), 'id'));

        $this->assertStatus(200, $this->request('GET', "/api/messages/$mine", $company));
        $this->assertStatus(403, $this->request('GET', "/api/messages/$theirs", $company));
        $this->assertStatus(403, $this->request('GET', "/api/messages/$mine", $otherCandidate));

        $this->assertStatus(200, $this->request('GET', '/api/messages', $this->admin()));
        self::assertCount(2, $this->json());
    }

    public function testOnlyAdminsEditOrDeleteMessages(): void
    {
        [$company, $candidate] = $this->companyWithApplicant();
        $id = $this->message($this->conversation($candidate, $company), $candidate, 'Original');

        $this->assertStatus(403, $this->request('PATCH', "/api/messages/$id", $candidate, ['content' => 'Rewritten']));
        $this->assertStatus(403, $this->request('DELETE', "/api/messages/$id", $company));
        self::assertSame('Original', $this->value('SELECT content FROM message WHERE id = ?', [$id]));

        $this->assertStatus(204, $this->request('DELETE', "/api/messages/$id", $this->admin()));
        self::assertSame(0, $this->rowCount('message'));
    }
}
