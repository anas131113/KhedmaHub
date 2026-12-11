<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CandidateProfileControllerTest extends WebTestCase
{
    public function testCandidateCanOnlyUpdateTheirOwnProfile(): void
    {
        $client = self::createClient();
        $email = 'candidate-'.bin2hex(random_bytes(8)).'@example.test';
        $password = 'Candidate-password-123';

        $client->request('GET', '/candidate/profile');
        self::assertResponseRedirects();
        self::assertSame('/login', parse_url($client->getResponse()->headers->get('Location'), PHP_URL_PATH));
        $client->request('GET', '/candidate/profile/edit');
        self::assertResponseRedirects();
        self::assertSame('/login', parse_url($client->getResponse()->headers->get('Location'), PHP_URL_PATH));

        $client->request('GET', '/register');
        self::assertResponseIsSuccessful();
        $registration = $client->getCrawler()->selectButton('Register')->form();
        $client->submit($registration, [
            'registration_form[firstName]' => 'Nesrine',
            'registration_form[lastName]' => 'Test',
            'registration_form[email]' => $email,
            'registration_form[plainPassword]' => $password,
            'registration_form[agreeTerms]' => '1',
        ]);
        self::assertResponseRedirects('/home');

        $users = self::getContainer()->get(UserRepository::class);
        $candidate = $users->findOneBy(['email' => $email]);
        self::assertInstanceOf(User::class, $candidate);
        $other = (new User())
            ->setFirstName('Autre')
            ->setLastName('Compte')
            ->setEmail('other-'.$email)
            ->setRoles(['ROLE_ENTERPRISE'])
            ->setPassword($candidate->getPassword());
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($other);
        $entityManager->flush();

        try {
            $client->loginUser($other);
            $client->request('GET', '/candidate/profile');
            self::assertResponseStatusCodeSame(403);
            $client->request('POST', '/candidate/profile/edit');
            self::assertResponseStatusCodeSame(403);
            $client->restart();

            $client->request('GET', '/candidate/profile');
            $client->followRedirect();
            $client->submitForm('Sign in', ['_username' => $email, '_password' => $password]);
            self::assertResponseRedirects();
            self::assertSame('/candidate/profile', parse_url($client->getResponse()->headers->get('Location'), PHP_URL_PATH));
            $client->followRedirect();
            self::assertSelectorTextContains('#candidate-name', 'Nesrine Test');
            self::assertSelectorTextContains('main', $email);
            self::assertSelectorTextContains('#candidate-bio + p', 'Aucune biographie renseignée.');

            $editUrl = '/candidate/profile/edit?id='.$other->getId();
            $client->request('GET', $editUrl);
            $client->submitForm('Enregistrer', ['candidate_profile[location]' => str_repeat('x', 256)]);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('main', 'La localisation ne peut pas dépasser 255 caractères.');

            $client->request('POST', $editUrl, ['candidate_profile' => ['location' => 'Sousse']]);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('main', 'Le formulaire a expiré.');

            $client->request('GET', $editUrl);
            $form = $client->getCrawler()->selectButton('Enregistrer')->form();
            $data = $form->getPhpValues();
            $data['candidate_profile']['roles'] = ['ROLE_ADMIN'];
            $client->request('POST', $editUrl, $data);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('main', 'Le formulaire contient des champs non autorisés.');

            $client->request('GET', $editUrl);
            $client->submitForm('Enregistrer', [
                'candidate_profile[bio]' => '<script>alert(1)</script>',
                'candidate_profile[location]' => 'Tunis',
            ]);
            self::assertResponseRedirects('/candidate/profile', 303);
            $client->followRedirect();
            self::assertSelectorTextContains('[role="status"]', 'Votre profil a bien été mis à jour.');
            self::assertSelectorTextContains('#candidate-location + p', 'Tunis');
            self::assertSelectorTextContains('#candidate-bio + p', '<script>alert(1)</script>');
            self::assertSelectorNotExists('main script');

            $users = self::getContainer()->get(UserRepository::class);
            self::assertEqualsCanonicalizing(['ROLE_CLIENT', 'ROLE_USER'], $users->find($candidate->getId())->getRoles());
            self::assertNull($users->find($other->getId())->getCandidateProfile());

            $entityManager = self::getContainer()->get(EntityManagerInterface::class);
            $otherCandidate = $users->find($other->getId());
            $otherCandidate->setRoles(['ROLE_CLIENT']);
            $entityManager->flush();

            $client->loginUser($otherCandidate);
            $client->request('GET', '/candidate/profile?id='.$candidate->getId());
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('#candidate-name', 'Autre Compte');
            self::assertSelectorTextContains('#candidate-location + p', 'Non renseignée');
            $client->request('GET', '/candidate/profile/edit?id='.$candidate->getId());
            $client->submitForm('Enregistrer', ['candidate_profile[location]' => 'Sfax']);
            self::assertResponseRedirects('/candidate/profile', 303);

            $users = self::getContainer()->get(UserRepository::class);
            self::assertSame('Sfax', $users->find($other->getId())->getCandidateProfile()->getLocation());
            self::assertSame('Tunis', $users->find($candidate->getId())->getCandidateProfile()->getLocation());
        } finally {
            $entityManager = self::getContainer()->get(EntityManagerInterface::class);
            $entityManager->remove($entityManager->find(User::class, $candidate->getId()));
            $entityManager->remove($entityManager->find(User::class, $other->getId()));
            $entityManager->flush();
        }
    }
}
