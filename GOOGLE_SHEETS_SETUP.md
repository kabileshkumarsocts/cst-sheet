# Google Sheets Integration Setup Guide

This guide will help you set up Google Sheets integration for the Employee Roster System.

## Prerequisites

1. A Google account
2. Access to Google Cloud Console
3. A Google Sheet where you want to display the roster

## Step 1: Create a Google Cloud Project

1. Go to [Google Cloud Console](https://console.cloud.google.com/)
2. Create a new project or select an existing one
3. Enable the Google Sheets API:
   - Go to "APIs & Services" > "Library"
   - Search for "Google Sheets API"
   - Click on it and press "Enable"

## Step 2: Create Service Account Credentials

1. Go to "APIs & Services" > "Credentials"
2. Click "Create Credentials" > "Service Account"
3. Fill in the service account details:
   - Name: `roster-system-service`
   - Description: `Service account for Employee Roster System`
4. Click "Create and Continue"
5. Skip the optional steps and click "Done"
6. Click on the created service account
7. Go to the "Keys" tab
8. Click "Add Key" > "Create new key"
9. Choose "JSON" format and download the file
10. Rename the downloaded file to `google-credentials.json`

## Step 3: Set Up Your Google Sheet

1. Create a new Google Sheet or use an existing one
2. Copy the Sheet ID from the URL:
   - The URL looks like: `https://docs.google.com/spreadsheets/d/SHEET_ID_HERE/edit`
   - Copy the `SHEET_ID_HERE` part
3. Share the sheet with your service account:
   - Click "Share" in the top right
   - Add the service account email (found in the JSON file as `client_email`)
   - Give it "Editor" permissions

## Step 4: Configure Your Laravel Application

1. Place the `google-credentials.json` file in the `storage/app/` directory
2. Add the following environment variable to your `.env` file:

```env
GOOGLE_SHEET_ID=your_sheet_id_here
```

Replace `your_sheet_id_here` with the actual Sheet ID from Step 3.

## Step 5: Test the Integration

1. Start your Laravel development server:
   ```bash
   php artisan serve
   ```

2. Go to the roster generation page
3. Generate a roster for any month/year
4. You should see a "View in Google Sheets" button on the schedule page
5. Click the button to open your Google Sheet with the roster data

## Troubleshooting

### Common Issues:

1. **"Google credentials file not found"**
   - Make sure `google-credentials.json` is in `storage/app/`
   - Check file permissions

2. **"Permission denied"**
   - Make sure you shared the sheet with the service account email
   - Verify the service account has "Editor" permissions

3. **"Sheet not found"**
   - Double-check the `GOOGLE_SHEET_ID` in your `.env` file
   - Make sure the Sheet ID is correct (no extra spaces or characters)

4. **"API not enabled"**
   - Go back to Google Cloud Console
   - Make sure Google Sheets API is enabled for your project

### File Structure:
```
storage/
  app/
    google-credentials.json  ← Place your credentials file here
```

### Environment Variables:
```env
GOOGLE_SHEET_ID=1BxiMVs0XRA5nFMdKvBdBZjgmUUqptlbs74OgvE2upms
```

## Security Notes

- Never commit the `google-credentials.json` file to version control
- Keep your service account credentials secure
- Regularly rotate your service account keys if needed
- The service account should only have access to the specific sheet you're using

## Features

Once set up, the system will:
- Automatically create a new sheet tab for each month/year
- Format the sheet with headers and styling
- Auto-resize columns for better readability
- Freeze the header row for easy scrolling
- Color-code different shift types (if you want to add this feature)

The roster data will be displayed in a clean, professional format that's easy to share and print.
