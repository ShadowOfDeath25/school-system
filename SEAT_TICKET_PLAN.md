# Seat Ticket Print Page — Implementation Plan

## Overview
Create a new page to print exam seat tickets (student name, academic year, semester, seat number, exam hall) with optional exam timetable on the back. Output: A4 PDF with 4 tickets per page (2×2 grid), duplex layout.

---

## Design Decisions (Locked)

- **Filters**: Year, Level, Grade, Language, Sorting, Semester (الأول/الثاني only), Classroom
- **Ticket Fields**: Student name, academic year, semester, seat number (large), exam hall ("لجنة X"), school header
- **Timetable Back**: Reuses `exam-timetable` endpoint logic (grade+language+semester final exams), repeated on each reverse cell
- **Hall Mapping**: Positional (sorted assignments sliced by hall capacity) — reuses `candidates` logic
- **PDF Format**: Spatie LaravelPdf, A4 portrait, 4 tickets (2×2 grid), duplex reverse for timetables
- **Missing Seats**: Show warning modal with count + "Continue Anyway" option
- **UI Placement**: New page under Control Panel section (alongside exam-halls, seat-numbers)
- **Permission**: `view student-reports`
- **UX**: Filters → Print button → PDF generation → preview modal → download/print

---

## Implementation Checklist

### Backend ✓

- [x] **1. Create Request: `GenerateSeatTicketsRequest`**
  - File: `app/Http/Requests/Student/Reports/GenerateSeatTicketsRequest.php`
  - Validation: academic_year (required), level, grade, language, sorting (nullable), semester (required, الأول/الثاني), classroom_id (nullable)
  - filters() method implemented

- [x] **2. Create Controller: `SeatTicketsController`**
  - File: `app/Http/Controllers/SeatTicketsController.php`
  - Endpoint: `GET /reports/students/seat-tickets`
  - Features: Sorting, filtering, hall mapping, timetable fetching, missing seat detection
  - Returns: JSON with preview_url (like other reports)

- [x] **3. Create Blade View: `resources/views/reports/seat_tickets.blade.php`**
  - File: `resources/views/reports/seat_tickets.blade.php`
  - 4 tickets per A4 page (2×2 grid)
  - Duplex layout: front = tickets, back = timetables
  - CSS print styles for page breaks

- [x] **4. Add Route: `routes/api.php`**
  - Route: `GET /reports/students/seat-tickets` → SeatTicketsController@generate
  - Middleware: `authorization:view student-reports`

### Frontend ✓

- [x] **5. Create React Component: `PrintSeatTickets.jsx`**
  - File: `frontend/src/components/pages/SeatNumbers/PrintSeatTickets.jsx`
  - Filters: year, level, grade, language, sorting, semester, classroom
  - Missing seats warning modal with "Continue Anyway" button
  - PDF preview via existing PDFPreviewContext

- [x] **6. Add Route: `frontend/src/routes/seatNumbers.jsx`**
  - Path: `/seat-numbers/print`
  - Permission gate: `view student-reports`
  - Sidebar auto-generates link

---

## Implementation Complete ✓

**Files Created:**
1. `app/Http/Requests/Student/Reports/GenerateSeatTicketsRequest.php`
2. `app/Http/Controllers/SeatTicketsController.php`
3. `resources/views/reports/seat_tickets.blade.php`
4. `frontend/src/components/pages/SeatNumbers/PrintSeatTickets.jsx`

**Files Modified:**
1. `routes/api.php` — Added route
2. `frontend/src/routes/seatNumbers.jsx` — Added component route

**Key Features:**
- ✓ Positional hall mapping (reuses exam-candidates logic)
- ✓ Timetable data fetching (reuses exam-timetable logic)
- ✓ Missing seat warning with force-continue option
- ✓ 4 tickets per A4 page (2×2 grid)
- ✓ Duplex layout (front=tickets, back=timetables)
- ✓ Full filtering (year, level, grade, language, sorting, semester, classroom)
- ✓ Permission gating (`view student-reports`)
- ✓ PDF preview via existing modal

---

## Notes

- Hall numbers computed on-the-fly; no new database tables needed
- Timetable on back is shared for all 4 students (same grade/language/semester = same final exams)
- Academic year auto-resolved from active year; can be overridden in filters
- Uses existing patterns from exam-candidates and exam-timetable
- Spatie LaravelPdf generates PDFs server-side
- Frontend integrates with existing PDFPreviewContext
- Sidebar link auto-generated from routing metadata
