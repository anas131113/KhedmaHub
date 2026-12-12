<?php

namespace App\Controller;

use App\Entity\CandidateProfile;
use App\Entity\CompanyProfile;
use App\Entity\User;
use App\Form\RegistrationFormType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register')]
    public function register(Request $request, UserPasswordHasherInterface $userPasswordHasher, EntityManagerInterface $entityManager): Response
    {
        $user = new User();
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $plainPassword */
            $plainPassword = $form->get('plainPassword')->getData();

            /** @var string $accountType */
            $accountType = $form->get('accountType')->getData();

            // encode the plain password
            $user->setPassword($userPasswordHasher->hashPassword($user, $plainPassword));

            $entityManager->persist($user);

            if ($accountType === 'enterprise') {
                $user->setRoles(['ROLE_ENTERPRISE']);

                $companyProfile = new CompanyProfile();
                $companyProfile->setUser($user);
                $companyProfile->setCompanyName($user->getFirstName().' '.$user->getLastName());
                $entityManager->persist($companyProfile);
            } else {
                $user->setRoles(['ROLE_CLIENT']);

                $candidateProfile = new CandidateProfile();
                $candidateProfile->setUser($user);
                $entityManager->persist($candidateProfile);
            }

            $entityManager->flush();

            // do anything else you need here, like send an email

            return $this->redirectToRoute('app_home');
        }

        return $this->render('registration/register.html.twig', [
            'registrationForm' => $form,
        ]);
    }
}