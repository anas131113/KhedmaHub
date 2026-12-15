<?php

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;

/**
 * Notifications: each user reads and marks only their own; admins manage all.
 */
final class NotificationTest extends ApiTestCase
{
    public function testUsersOnlyListTheirOwnNotifications(): void
    {
        $me = $this->candidate('me@test.local');
        $mine = $this->notification($me, 'For me');
        $this->notification($this->company('other@test.local'), 'Not for me');

        $this->assertStatus(200, $this->request('GET', '/api/notifications', $me));
        $data = $this->json();

        self::assertSame([$mine], array_column($data, 'id'));
        self::assertSame('For me', $data[0]['message']);
    }

    public function testAnAdminListsAllNotifications(): void
    {
        $this->notification($this->candidate());
        $this->notification($this->company());

        $this->assertStatus(200, $this->request('GET', '/api/notifications', $this->admin()));
        self::assertCount(2, $this->json());
    }

    public function testShowIsLimitedToTheRecipientAndAdmins(): void
    {
        $me = $this->candidate('me@test.local');
        $id = $this->notification($me);

        $this->assertStatus(200, $this->request('GET', "/api/notifications/$id", $me));
        $this->assertStatus(200, $this->request('GET', "/api/notifications/$id", $this->admin()));
        $this->assertStatus(403, $this->request('GET', "/api/notifications/$id", $this->candidate('other@test.local')));
        $this->assertStatus(403, $this->request('GET', "/api/notifications/$id", $this->company()));
        $this->assertStatus(401, $this->request('GET', "/api/notifications/$id"));
        $this->assertStatus(404, $this->request('GET', '/api/notifications/999999', $me));
    }

    public function testARecipientMarksTheirNotificationAsRead(): void
    {
        $me = $this->company();
        $id = $this->notification($me);

        $this->assertStatus(200, $this->request('PATCH', "/api/notifications/$id", $me, ['isRead' => true]));
        self::assertSame(1, (int) $this->value('SELECT is_read FROM notification WHERE id = ?', [$id]));
    }

    public function testMarkingAsUnreadIsRejected(): void
    {
        $me = $this->candidate();
        $id = $this->notification($me, isRead: true);

        $this->assertValidationError('isRead', $this->request('PATCH', "/api/notifications/$id", $me, ['isRead' => false]));
        self::assertSame(1, (int) $this->value('SELECT is_read FROM notification WHERE id = ?', [$id]));
    }

    public function testARecipientCannotChangeAnythingButTheReadFlag(): void
    {
        $me = $this->candidate();
        $other = $this->candidate('other@test.local');
        $id = $this->notification($me, 'Original');

        $this->request('PATCH', "/api/notifications/$id", $me, ['isRead' => true, 'message' => 'Rewritten', 'userId' => $other->userId]);

        self::assertSame('Original', $this->value('SELECT message FROM notification WHERE id = ?', [$id]));
        self::assertSame($me->userId, (int) $this->value('SELECT user_id FROM notification WHERE id = ?', [$id]));
    }

    public function testOnlyPatchIsAllowedForRecipients(): void
    {
        $me = $this->candidate();
        $id = $this->notification($me);

        $this->assertStatus(403, $this->request('PUT', "/api/notifications/$id", $me, ['isRead' => true]));
        self::assertSame(0, (int) $this->value('SELECT is_read FROM notification WHERE id = ?', [$id]));
    }

    public function testNobodyElseCanMarkANotification(): void
    {
        $id = $this->notification($this->candidate('me@test.local'));

        $this->assertStatus(403, $this->request('PATCH', "/api/notifications/$id", $this->candidate('other@test.local'), ['isRead' => true]));
        $this->assertStatus(403, $this->request('PATCH', "/api/notifications/$id", $this->company(), ['isRead' => true]));
        $this->assertStatus(401, $this->request('PATCH', "/api/notifications/$id", null, ['isRead' => true]));
        self::assertSame(0, (int) $this->value('SELECT is_read FROM notification WHERE id = ?', [$id]));
    }

    public function testAnAdminCreatesEditsAndDeletesNotifications(): void
    {
        $admin = $this->admin();
        $user = $this->candidate();

        $this->assertStatus(201, $this->request('POST', '/api/notifications', $admin, ['message' => 'Welcome', 'userId' => $user->userId]));
        $id = $this->json()['id'];
        self::assertSame(0, (int) $this->value('SELECT is_read FROM notification WHERE id = ?', [$id]));

        $this->assertStatus(200, $this->request('PATCH', "/api/notifications/$id", $admin, ['message' => 'Edited']));
        self::assertSame('Edited', $this->value('SELECT message FROM notification WHERE id = ?', [$id]));

        $this->assertStatus(204, $this->request('DELETE', "/api/notifications/$id", $admin));
        self::assertSame(0, $this->rowCount('notification'));
    }

    public function testAdminCreateIsValidated(): void
    {
        $this->assertValidationError('message', $this->request('POST', '/api/notifications', $this->admin(), ['message' => '', 'userId' => $this->candidate()->userId]));
        $this->assertValidationError('userId', $this->request('POST', '/api/notifications', $this->admin(), ['message' => 'x', 'userId' => 999999]));
    }

    public function testOnlyAdminsCreateOrDelete(): void
    {
        $me = $this->candidate();
        $id = $this->notification($me);

        $this->assertStatus(403, $this->request('POST', '/api/notifications', $me, ['message' => 'Spam', 'userId' => $me->userId]));
        $this->assertStatus(403, $this->request('DELETE', "/api/notifications/$id", $me));
        self::assertSame(1, $this->rowCount('notification'));
    }
}
