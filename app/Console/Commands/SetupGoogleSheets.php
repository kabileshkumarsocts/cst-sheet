<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class SetupGoogleSheets extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'roster:setup-google-sheets {sheet_id?}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Setup Google Sheets integration for the roster system';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('🔧 Setting up Google Sheets integration...');
        
        // Check if credentials file exists
        $credentialsPath = storage_path('app/google-credentials.json');
        if (!File::exists($credentialsPath)) {
            $this->error('❌ Google credentials file not found!');
            $this->line('Please follow these steps:');
            $this->line('1. Go to Google Cloud Console');
            $this->line('2. Create a service account and download the JSON credentials');
            $this->line('3. Save the file as "google-credentials.json" in storage/app/');
            $this->line('4. Run this command again');
            return 1;
        }
        
        $this->info('✅ Google credentials file found');
        
        // Get or ask for sheet ID
        $sheetId = $this->argument('sheet_id');
        if (!$sheetId) {
            $sheetId = $this->ask('Enter your Google Sheet ID');
        }
        
        if (!$sheetId) {
            $this->error('❌ Sheet ID is required');
            return 1;
        }
        
        // Update .env file
        $envPath = base_path('.env');
        if (!File::exists($envPath)) {
            $this->error('❌ .env file not found');
            return 1;
        }
        
        $envContent = File::get($envPath);
        
        // Check if GOOGLE_SHEET_ID already exists
        if (strpos($envContent, 'GOOGLE_SHEET_ID=') !== false) {
            $envContent = preg_replace('/GOOGLE_SHEET_ID=.*/', "GOOGLE_SHEET_ID={$sheetId}", $envContent);
        } else {
            $envContent .= "\nGOOGLE_SHEET_ID={$sheetId}\n";
        }
        
        File::put($envPath, $envContent);
        
        $this->info('✅ Google Sheet ID added to .env file');
        
        // Test the connection
        $this->info('🧪 Testing Google Sheets connection...');
        try {
            $googleSheetsService = new \App\Services\GoogleSheetsService();
            $this->info('✅ Google Sheets connection successful!');
            $this->line('📊 Sheet URL: ' . $googleSheetsService->getSheetUrl());
        } catch (\Exception $e) {
            $this->error('❌ Google Sheets connection failed: ' . $e->getMessage());
            $this->line('Please check:');
            $this->line('1. Your credentials file is correct');
            $this->line('2. The sheet ID is correct');
            $this->line('3. The sheet is shared with your service account');
            return 1;
        }
        
        $this->info('🎉 Google Sheets integration setup complete!');
        $this->line('You can now generate rosters and they will be automatically exported to Google Sheets.');
        
        return 0;
    }
}
