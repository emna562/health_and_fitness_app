<?php

namespace App\Controller;

use App\Entity\Service;
use App\Form\ServiceType;
use App\Repository\ServiceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\SluggerInterface;

class ServiceController extends AbstractController
{
    #[Route('/service', name: 'app_services')]
    public function index(ServiceRepository $repo): Response
    {
        $services = $repo->findAll();

        return $this->render('service/index.html.twig', [
            'services' => $services,
        ]);
    }

    #[Route('/admin/service/new', name: 'app_service_new')]
    #[IsGranted('ROLE_ADMIN', message: 'Accès réservé aux administrateurs')]
    public function new(Request $request, EntityManagerInterface $em, SluggerInterface $slugger): Response
    {
        $service = new Service();
        $form = $this->createForm(ServiceType::class, $service);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile|null $imageFile */
            $imageFile = $form->get('imageFile')->getData();

            if ($imageFile) {
                $originalFilename = pathinfo($imageFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeFilename = $slugger->slug($originalFilename);
                $newFilename = $safeFilename.'-'.uniqid().'.'.$imageFile->guessExtension();

                // Créer le répertoire s'il n'existe pas
                $targetDir = $this->getParameter('kernel.project_dir').'/public/uploads/services';
                if (!file_exists($targetDir)) {
                    mkdir($targetDir, 0777, true);
                }

                // Déplacer le fichier
                try {
                    $imageFile->move($targetDir, $newFilename);
                    $service->setImage('/uploads/services/'.$newFilename);
                } catch (\Exception $e) {
                    $this->addFlash('warning', 'Erreur lors du téléchargement de l\'image: '.$e->getMessage());
                }
            }

            try {
                $em->persist($service);
                $em->flush();
                
                $this->addFlash('success', '✅ Service ajouté avec succès !');
                return $this->redirectToRoute('app_services');
                
            } catch (\Exception $e) {
                $this->addFlash('error', 'Erreur lors de l\'enregistrement: '.$e->getMessage());
            }
        } elseif ($form->isSubmitted() && !$form->isValid()) {
            $this->addFlash('error', 'Veuillez corriger les erreurs dans le formulaire.');
        }

        return $this->render('service/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/service/{id}', name: 'app_service_show', requirements: ['id' => '\d+'])]
    public function show(Service $service): Response
    {
        return $this->render('service/show.html.twig', [
            'service' => $service,
        ]);
    }

    #[Route('/admin/service/{id}/edit', name: 'app_service_edit', requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function edit(Request $request, Service $service, EntityManagerInterface $em, SluggerInterface $slugger): Response
    {
        $form = $this->createForm(ServiceType::class, $service);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile|null $imageFile */
            $imageFile = $form->get('imageFile')->getData();

            if ($imageFile) {
                $originalFilename = pathinfo($imageFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeFilename = $slugger->slug($originalFilename);
                $newFilename = $safeFilename.'-'.uniqid().'.'.$imageFile->guessExtension();

                $targetDir = $this->getParameter('kernel.project_dir').'/public/uploads/services';
                if (!file_exists($targetDir)) {
                    mkdir($targetDir, 0777, true);
                }

                try {
                    $imageFile->move($targetDir, $newFilename);
                    
                    // Supprimer l'ancienne image si elle existe
                    if ($service->getImage()) {
                        $oldImage = $this->getParameter('kernel.project_dir').'/public'.$service->getImage();
                        if (file_exists($oldImage)) {
                            unlink($oldImage);
                        }
                    }
                    
                    $service->setImage('/uploads/services/'.$newFilename);
                } catch (\Exception $e) {
                    $this->addFlash('warning', 'Erreur lors du téléchargement de l\'image: '.$e->getMessage());
                }
            }

            try {
                $em->flush();
                $this->addFlash('success', '✅ Service modifié avec succès !');
                return $this->redirectToRoute('app_services');
            } catch (\Exception $e) {
                $this->addFlash('error', 'Erreur lors de la modification: '.$e->getMessage());
            }
        }

        return $this->render('service/edit.html.twig', [
            'form' => $form->createView(),
            'service' => $service,
        ]);
    }

    #[Route('/admin/service/{id}/delete', name: 'app_service_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, Service $service, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('delete'.$service->getId(), $request->request->get('_token'))) {
            try {
                // Supprimer l'image associée si elle existe
                if ($service->getImage()) {
                    $imagePath = $this->getParameter('kernel.project_dir').'/public'.$service->getImage();
                    if (file_exists($imagePath)) {
                        unlink($imagePath);
                    }
                }

                $em->remove($service);
                $em->flush();
                
                $this->addFlash('success', '✅ Service supprimé avec succès !');
            } catch (\Exception $e) {
                $this->addFlash('error', 'Erreur lors de la suppression: '.$e->getMessage());
            }
        } else {
            $this->addFlash('error', 'Token CSRF invalide.');
        }

        return $this->redirectToRoute('app_services');
    }
}