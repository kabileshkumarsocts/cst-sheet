<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Roster - {{ date('F Y', mktime(0, 0, 0, $rosterData['month'], 1, $rosterData['year'])) }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
            font-size: 12px;
        }
        .roster-table {
            font-size: 11px;
        }
        .table th, .table td {
            padding: 4px 6px;
            vertical-align: middle;
            border: 1px solid #dee2e6;
        }
        .table th {
            background-color: #e9ecef;
            font-weight: bold;
            text-align: center;
        }
        .weekoff {
            background-color: #ffebee;
            color: #c62828;
            font-weight: bold;
        }
        .covering {
            background-color: #e8f5e8;
            color: #2e7d32;
        }
        .day-shift {
            background-color: #fff3e0;
        }
        .evening-shift {
            background-color: #f3e5f5;
        }
        .night-shift {
            background-color: #e3f2fd;
        }
        .sunday {
            background-color: #fce4ec;
        }
        .print-btn {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1000;
        }
        @media print {
            .print-btn {
                display: none;
            }
            body {
                font-size: 10px;
            }
            .roster-table {
                font-size: 9px;
            }
        }
    </style>
</head>
<body>
    <div class="print-btn">
        <button class="btn btn-primary me-2" onclick="window.print()">
            <i class="bi bi-printer"></i> Print Schedule
        </button>
        @if(isset($googleSheetsUrl) && $googleSheetsUrl)
            <a href="{{ $googleSheetsUrl }}" target="_blank" class="btn btn-success">
                <i class="bi bi-google"></i> View in Google Sheets
            </a>
        @endif
    </div>

    <div class="container-fluid mt-3">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h3 class="mb-0 text-center">
                            Employee Roster - {{ date('F Y', mktime(0, 0, 0, $rosterData['month'], 1, $rosterData['year'])) }}
                        </h3>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-bordered roster-table mb-0">
                                <thead>
                                    <tr>
                                        <th style="width: 80px;">Date</th>
                                        <th style="width: 80px;">Day</th>
                                        @foreach($rosterData['employees'] as $employee)
                                            <th style="width: 120px;">{{ $employee->name }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($rosterData['roster_matrix'] as $dayData)
                                        <tr class="{{ $dayData['day'] === 'Sunday' ? 'sunday' : '' }}">
                                            <td class="text-center fw-bold">{{ $dayData['date'] }}</td>
                                            <td class="text-center fw-bold">{{ $dayData['day'] }}</td>
                                            @foreach($rosterData['employees'] as $employee)
                                                @php
                                                    $empData = $dayData['employees'][$employee->id];
                                                    $cellClass = '';
                                                    
                                                    if ($empData['is_weekoff']) {
                                                        $cellClass = 'weekoff';
                                                    } elseif ($empData['is_covering']) {
                                                        $cellClass = 'covering';
                                                    } else {
                                                        $shift = $empData['assigned'];
                                                        if (strpos($shift, '08:00 AM') !== false) {
                                                            $cellClass = 'day-shift';
                                                        } elseif (strpos($shift, '06:00 PM') !== false) {
                                                            $cellClass = 'evening-shift';
                                                        } elseif (strpos($shift, '10:00 PM') !== false) {
                                                            $cellClass = 'night-shift';
                                                        }
                                                    }
                                                @endphp
                                                <td class="text-center {{ $cellClass }}">
                                                    {{ $empData['assigned'] }}
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Legend -->
        <div class="row mt-3">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Legend</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3">
                                <div class="d-flex align-items-center mb-2">
                                    <div class="weekoff me-2" style="width: 20px; height: 20px; border: 1px solid #ccc;"></div>
                                    <span>Week Off</span>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="d-flex align-items-center mb-2">
                                    <div class="covering me-2" style="width: 20px; height: 20px; border: 1px solid #ccc;"></div>
                                    <span>Covering Shift</span>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="d-flex align-items-center mb-2">
                                    <div class="day-shift me-2" style="width: 20px; height: 20px; border: 1px solid #ccc;"></div>
                                    <span>Day Shift (8AM-6PM)</span>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="d-flex align-items-center mb-2">
                                    <div class="evening-shift me-2" style="width: 20px; height: 20px; border: 1px solid #ccc;"></div>
                                    <span>Evening Shift (6PM-4AM)</span>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-3">
                                <div class="d-flex align-items-center mb-2">
                                    <div class="night-shift me-2" style="width: 20px; height: 20px; border: 1px solid #ccc;"></div>
                                    <span>Night Shift (10PM-8AM)</span>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="d-flex align-items-center mb-2">
                                    <div class="sunday me-2" style="width: 20px; height: 20px; border: 1px solid #ccc;"></div>
                                    <span>Sunday</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Employee Summary -->
        <div class="row mt-3">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Employee Summary</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead>
                                    <tr>
                                        <th>Employee</th>
                                        <th>Default Shift</th>
                                        <th>Week Offs</th>
                                        <th>Covering Days</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($rosterData['employees'] as $employee)
                                        @php
                                            $weekoffs = 0;
                                            $covering = 0;
                                            foreach($rosterData['roster_matrix'] as $dayData) {
                                                $empData = $dayData['employees'][$employee->id];
                                                if ($empData['is_weekoff']) $weekoffs++;
                                                if ($empData['is_covering']) $covering++;
                                            }
                                        @endphp
                                        <tr>
                                            <td>{{ $employee->name }}</td>
                                            <td>{{ $employee->shift_timing }}</td>
                                            <td>{{ $weekoffs }}</td>
                                            <td>{{ $covering }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mt-3">
            <div class="col-12 text-center">
                <a href="{{ route('roster.index') }}" class="btn btn-secondary">Generate New Roster</a>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
