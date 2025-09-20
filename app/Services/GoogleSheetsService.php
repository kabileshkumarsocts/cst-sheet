<?php

namespace App\Services;

use Google\Client;
use Google\Service\Sheets;
use Google\Service\Sheets\ValueRange;
use Google\Service\Sheets\BatchUpdateSpreadsheetRequest;
use Google\Service\Sheets\ClearValuesRequest;
use Illuminate\Support\Facades\Log;

class GoogleSheetsService
{
    private $client;
    private $service;
    private $spreadsheetId;

    public function __construct()
    {
        $this->client = new Client();
        $this->client->setApplicationName('Employee Roster System');
        $this->client->setScopes([Sheets::SPREADSHEETS]);
        $this->client->setAccessType('offline');
        
        // Set the credentials file path
        $credentialsPath = storage_path('app/google-credentials.json');
        if (file_exists($credentialsPath)) {
            $this->client->setAuthConfig($credentialsPath);
        } else {
            throw new \Exception('Google credentials file not found at: ' . $credentialsPath);
        }
        
        $this->service = new Sheets($this->client);
        $this->spreadsheetId = config('services.google.sheet_id');
    }

    /**
     * Export roster data to Google Sheets
     */
    public function exportRoster(array $rosterData): bool
    {
        try {
            $sheetName = $this->getSheetName($rosterData['year'], $rosterData['month']);
            Log::info("Exporting roster to sheet: {$sheetName}");

            // Create or get the sheet
            $this->createOrGetSheet($sheetName);
            
            // Clear existing data
            $this->clearSheet($sheetName);
            
            // Prepare the data
            $data = $this->prepareRosterData($rosterData);
            Log::info('Prepared roster data:', $data);
            
            // Write the data to the sheet
            $this->writeDataToSheet($sheetName, $data);
            
            // Format the sheet
            $this->formatSheet($sheetName, $rosterData);
            
            Log::info("Roster successfully exported to Google Sheets: {$sheetName}");
            return true;
        } catch (\Exception $e) {
            Log::error('Google Sheets export failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get sheet name based on year and month
     */
    private function getSheetName(int $year, int $month): string
    {
        $monthName = date('F', mktime(0, 0, 0, $month, 1));
        return "{$monthName} {$year}";
    }

    /**
     * Create or get the sheet
     */
    private function createOrGetSheet(string $sheetName): void
    {
        try {
            $spreadsheet = $this->service->spreadsheets->get($this->spreadsheetId);
            $sheetExists = false;
            
            foreach ($spreadsheet->getSheets() as $sheet) {
                if ($sheet->getProperties()->getTitle() === $sheetName) {
                    $sheetExists = true;
                    break;
                }
            }
            
            if (!$sheetExists) {
                Log::info("Creating new sheet: {$sheetName}");

                $request = new \Google\Service\Sheets\AddSheetRequest();
                $properties = new \Google\Service\Sheets\SheetProperties();
                $properties->setTitle($sheetName);
                $request->setProperties($properties);
                
                $batchUpdateRequest = new BatchUpdateSpreadsheetRequest();
                $batchUpdateRequest->setRequests([['addSheet' => $request]]);
                
                $this->service->spreadsheets->batchUpdate($this->spreadsheetId, $batchUpdateRequest);
            } else {
                Log::info("Sheet already exists: {$sheetName}");
            }
        } catch (\Exception $e) {
            Log::error('Error creating/getting sheet: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Clear the sheet content
     */
    private function clearSheet(string $sheetName): void
    {
        $range = "{$sheetName}!A:Z";
        Log::info("Clearing sheet data for range: {$range}");

        $requestBody = new ClearValuesRequest();

        $this->service->spreadsheets_values->clear(
            $this->spreadsheetId,
            $range,
            $requestBody
        );
    }

    /**
     * Prepare roster data for Google Sheets
     */
    private function prepareRosterData(array $rosterData): array
    {
        $data = [];
        
        // Header row
        $header = ['Date', 'Day'];
        foreach ($rosterData['employees'] as $employee) {
            $header[] = $employee->name;
            $header[] = ' Attendance';  
        }
        $data[] = $header;
        
        // Data rows
        foreach ($rosterData['roster_matrix'] as $dayData) {
            $row = [
                $dayData['date'],
                $dayData['day']
            ];
            
            foreach ($rosterData['employees'] as $employee) {
                $empData = $dayData['employees'][$employee->id] ?? ['assigned' => ''];
                $row[] = $empData['assigned'];
                $row[] = ''; 
            }
            
            $data[] = $row;
        }
        
        return $data;
    }

    /**
     * Write data to the sheet
     */
    private function writeDataToSheet(string $sheetName, array $data): void
    {
        $range = "{$sheetName}!A1";
        Log::info("Writing data to sheet: {$range}");

        $requestBody = new ValueRange();
        $requestBody->setValues($data);
        
        $this->service->spreadsheets_values->update(
            $this->spreadsheetId,
            $range,
            $requestBody,
            ['valueInputOption' => 'RAW'] // ✅ fixed to ensure data writes
        );
    }
    

    /**
     * Format the sheet
     */
    private function formatSheet(string $sheetName, array $rosterData): void
{
    try {
        $requests = [];

        // Get sheet ID
        $spreadsheet = $this->service->spreadsheets->get($this->spreadsheetId);
        $sheetId = null;
        foreach ($spreadsheet->getSheets() as $sheet) {
            if ($sheet->getProperties()->getTitle() === $sheetName) {
                $sheetId = $sheet->getProperties()->getSheetId();
                break;
            }
        }

        if ($sheetId === null) return;

        $totalRows = count($rosterData['roster_matrix']);
        $totalCols = 2 + (count($rosterData['employees']) * 2); // Date + Day + (Shift + Status per employee)

        // 1️⃣ Header formatting
        $requests[] = [
            'repeatCell' => [
                'range' => [
                    'sheetId' => $sheetId,
                    'startRowIndex' => 0,
                    'endRowIndex' => 1,
                    'startColumnIndex' => 0,
                    'endColumnIndex' => $totalCols,
                ],
                'cell' => [
                    'userEnteredFormat' => [
                        'backgroundColor' => ['red' => 0.0, 'green' => 0.4, 'blue' => 0.8], // blue header
                        'textFormat' => [
                            'foregroundColor' => ['red' => 1.0, 'green' => 1.0, 'blue' => 1.0],
                            'bold' => true
                        ]
                    ]
                ],
                'fields' => 'userEnteredFormat(backgroundColor,textFormat)'
            ]
        ];

        // 2️⃣ Freeze header row
        $requests[] = [
            'updateSheetProperties' => [
                'properties' => [
                    'sheetId' => $sheetId,
                    'gridProperties' => ['frozenRowCount' => 1]
                ],
                'fields' => 'gridProperties.frozenRowCount'
            ]
        ];

        // 3️⃣ Auto-resize columns
        $requests[] = [
            'autoResizeDimensions' => [
                'dimensions' => [
                    'sheetId' => $sheetId,
                    'dimension' => 'COLUMNS',
                    'startIndex' => 0,
                    'endIndex' => $totalCols
                ]
            ]
        ];

        // 4️⃣ WEEKOFF conditional formatting
        $requests[] = [
            'addConditionalFormatRule' => [
                'rule' => [
                    'ranges' => [
                        [
                            'sheetId' => $sheetId,
                            'startRowIndex' => 1,
                            'endRowIndex' => $totalRows + 1,
                            'startColumnIndex' => 2, // shift columns start after Date + Day
                            'endColumnIndex' => 2 + (count($rosterData['employees']) * 2),
                        ]
                    ],
                    'booleanRule' => [
                        'condition' => [
                            'type' => 'TEXT_EQ',
                            'values' => [['userEnteredValue' => 'WEEKOFF']]
                        ],
                        'format' => [
                            'backgroundColor' => ['red' => 0.7, 'green' => 0.9, 'blue' => 0.9], // mild pastel teal
                            'textFormat' => [
                                'foregroundColor' => ['red' => 0.0, 'green' => 0.2, 'blue' => 0.2],
                                'bold' => true
                            ]
                        ]
                    ]
                ],
                'index' => 0
            ]
        ];

        // 5️⃣ Status columns: dropdown + conditional formatting
        $colIndex = 2; // first employee shift column
        foreach ($rosterData['employees'] as $employee) {
            $statusColIndex = $colIndex + 1;

            // ✅ Dropdown: Present/Absent
            $requests[] = [
                'setDataValidation' => [
                    'range' => [
                        'sheetId' => $sheetId,
                        'startRowIndex' => 1,
                        'endRowIndex' => $totalRows + 1,
                        'startColumnIndex' => $statusColIndex,
                        'endColumnIndex' => $statusColIndex + 1,
                    ],
                    'rule' => [
                        'condition' => [
                            'type' => 'ONE_OF_LIST',
                            'values' => [
                                ['userEnteredValue' => 'Present'],
                                ['userEnteredValue' => 'Absent']
                            ]
                        ],
                        'showCustomUi' => true
                    ]
                ]
            ];

            // Conditional formatting for Present → light green
            $requests[] = [
                'addConditionalFormatRule' => [
                    'rule' => [
                        'ranges' => [
                            [
                                'sheetId' => $sheetId,
                                'startRowIndex' => 1,
                                'endRowIndex' => $totalRows + 1,
                                'startColumnIndex' => $statusColIndex,
                                'endColumnIndex' => $statusColIndex + 1,
                            ]
                        ],
                        'booleanRule' => [
                            'condition' => [
                                'type' => 'TEXT_EQ',
                                'values' => [['userEnteredValue' => 'Present']]
                            ],
                            'format' => [
                                'backgroundColor' => ['red' => 0.6, 'green' => 0.9, 'blue' => 0.6],
                                'textFormat' => [
                                    'foregroundColor' => ['red' => 0.0, 'green' => 0.3, 'blue' => 0.0],
                                    'bold' => true
                                ]
                            ]
                        ]
                    ],
                    'index' => 0
                ]
            ];

            // Conditional formatting for Absent → light red
            $requests[] = [
                'addConditionalFormatRule' => [
                    'rule' => [
                        'ranges' => [
                            [
                                'sheetId' => $sheetId,
                                'startRowIndex' => 1,
                                'endRowIndex' => $totalRows + 1,
                                'startColumnIndex' => $statusColIndex,
                                'endColumnIndex' => $statusColIndex + 1,
                            ]
                        ],
                        'booleanRule' => [
                            'condition' => [
                                'type' => 'TEXT_EQ',
                                'values' => [['userEnteredValue' => 'Absent']]
                            ],
                            'format' => [
                                'backgroundColor' => ['red' => 0.95, 'green' => 0.6, 'blue' => 0.6],
                                'textFormat' => [
                                    'foregroundColor' => ['red' => 0.4, 'green' => 0.0, 'blue' => 0.0],
                                    'bold' => true
                                ]
                            ]
                        ]
                    ],
                    'index' => 0
                ]
            ];

            $colIndex += 2; // move to next employee pair
        }

        // Apply all requests
        if (!empty($requests)) {
            $batchUpdateRequest = new BatchUpdateSpreadsheetRequest();
            $batchUpdateRequest->setRequests($requests);
            $this->service->spreadsheets->batchUpdate($this->spreadsheetId, $batchUpdateRequest);
        }

        Log::info("Sheet formatting applied for: {$sheetName}");

    } catch (\Exception $e) {
        Log::error('Error formatting sheet: ' . $e->getMessage());
    }
}


    /**
     * Get the Google Sheets URL
     */
    public function getSheetUrl(): string
    {
        return "https://docs.google.com/spreadsheets/d/{$this->spreadsheetId}/edit";
    }
}
