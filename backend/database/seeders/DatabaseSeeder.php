<?php

namespace Database\Seeders;

use App\Enums\DeliveryRequestStatus;
use App\Enums\DocumentType;
use App\Enums\DriverProfileStatus;
use App\Enums\UserRole;
use App\Models\ContentPage;
use App\Models\FaqItem;
use App\Models\User;
use App\Services\SystemSettings;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * US-804 §3.4 — `migrate:fresh --seed` gives a demo-ready platform:
 * one admin, system_settings defaults, approved demo drivers, a client with
 * publishable OPEN requests, and starter legal/FAQ content. Idempotent.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@inhaz.com'],
            ['name' => 'Admin User', 'phone' => '+212600000000', 'role' => UserRole::Admin, 'password' => bcrypt('password')]
        );

        $settings = app(SystemSettings::class);
        foreach (SystemSettings::defaults() as $key => $value) {
            $settings->set($key, $value, $admin);
        }

        $this->seedDriver($admin, 'driver@inhaz.com', 'Driver Van', '+212600000001', 'Renault', 'Kangoo', '12345-A-1', 33.5890, -7.6036);
        $this->seedDriver($admin, 'driver2@inhaz.com', 'Driver Triporteur', '+212600000003', 'Docker', '200cc', '67890-B-6', 30.4202, -9.5982);

        $client = User::firstOrCreate(
            ['email' => 'client@inhaz.com'],
            ['name' => 'Client User', 'phone' => '+212600000002', 'role' => UserRole::Client]
        );
        if (! $client->customerProfile) {
            $client->customerProfile()->create(['name' => $client->name]);
        }

        if ($client->deliveryRequests()->count() === 0) {
            $this->seedRequest($client, 'Livraison de meubles', 'Un canapé et deux chaises', 'fourgonnette', 250, 50,
                ['Maarif, Casablanca', 33.5861, -7.6326], ['Ain Diab, Casablanca', 33.5928, -7.6800]);
            $this->seedRequest($client, 'Réfrigérateur', 'Frigo 300L, à manipuler debout', 'fourgonnette', 180, 70,
                ['Gauthier, Casablanca', 33.5935, -7.6263], ['Hay Hassani, Casablanca', 33.5592, -7.6656]);
            $this->seedRequest($client, 'Cartons déménagement', '10 cartons moyens', 'triporteur', 80, 40,
                ['Talborjt, Agadir', 30.4258, -9.5981], ['Hay Mohammadi, Agadir', 30.4012, -9.5602]);
        }

        $this->seedContent();
    }

    private function seedDriver(User $admin, string $email, string $name, string $phone, string $brand, string $model, string $plate, float $lat, float $lng): void
    {
        $driver = User::firstOrCreate(
            ['email' => $email],
            ['name' => $name, 'phone' => $phone, 'role' => UserRole::Driver]
        );

        if ($driver->driverProfile) {
            return;
        }

        $profile = $driver->driverProfile()->create([
            'status' => DriverProfileStatus::Approved,
            'approved_at' => now(),
            'current_latitude' => $lat,
            'current_longitude' => $lng,
        ]);

        $profile->vehicle()->create(['brand' => $brand, 'model' => $model, 'registration_number' => $plate]);

        foreach (DocumentType::cases() as $type) {
            $profile->documents()->create([
                'type' => $type,
                'file' => 'demo/'.strtolower($type->value).'.pdf',
                'status' => DriverProfileStatus::Approved,
                'verified_at' => now(),
                'verified_by' => $admin->id,
            ]);
        }
    }

    private function seedRequest(User $client, string $title, string $description, string $vehicle, float $price, float $weight, array $from, array $to): void
    {
        $request = $client->deliveryRequests()->create([
            'title' => $title,
            'description' => $description,
            'vehicle_type' => $vehicle,
            'proposed_price' => $price,
            'package_weight' => $weight,
            'status' => DeliveryRequestStatus::Open,
        ]);

        $request->stops()->createMany([
            ['type' => 'PICKUP', 'address' => $from[0], 'latitude' => $from[1], 'longitude' => $from[2], 'order' => 0],
            ['type' => 'DESTINATION', 'address' => $to[0], 'latitude' => $to[1], 'longitude' => $to[2], 'order' => 1],
        ]);
    }

    private function seedContent(): void
    {
        ContentPage::firstOrCreate(['slug' => 'privacy', 'locale' => 'fr'], [
            'title' => 'Politique de confidentialité',
            'body_md' => "# Politique de confidentialité\n\ninHaz collecte votre numéro de téléphone, votre position pendant une course et les photos de vos colis uniquement pour fournir le service de transport.",
        ]);
        ContentPage::firstOrCreate(['slug' => 'about', 'locale' => 'fr'], [
            'title' => 'À propos d\'inHaz',
            'body_md' => "# inHaz\n\nPlateforme marocaine de transport urbain d'objets encombrants entre particuliers et chauffeurs indépendants.",
        ]);

        $faq = [
            ['client', 'Comment est fixé le prix ?', 'Vous proposez un prix, les chauffeurs acceptent ou font une contre-offre. Vous choisissez l\'offre qui vous convient.'],
            ['payments', 'Comment se fait le paiement ?', 'Le paiement se fait en espèces au chauffeur à la livraison.'],
            ['driver', 'Pourquoi ne puis-je pas passer en ligne ?', 'Votre compte doit être approuvé et votre solde de commission ne doit pas dépasser la limite autorisée.'],
        ];
        foreach ($faq as $i => [$category, $question, $answer]) {
            FaqItem::firstOrCreate(['question' => $question, 'locale' => 'fr'], [
                'category' => $category, 'answer' => $answer, 'sort_order' => $i,
            ]);
        }
    }
}
