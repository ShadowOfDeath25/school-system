# Brag plan: School Management System (مدرسة التربية الحديثة الخاصة)

**One-liner:** A school platform that runs exam week: seat numbers, secret numbers and the marks control sheet, all in one place.
**For:** school admins and exam control staff (Arabic, RTL).
**Angle:** Exam week without the lost paper. The control workflow (seat numbers, secret numbers, control sheet) is the focus.
**Hook (0-3s):** "ورقة واحدة تضيع... وتضيع الدرجات" (one lost sheet, and the marks are gone).
**Punchline:** "الكونترول بدون ورق ضائع" (control without the lost paper).
**Share caption:** وداعاً للورق الضائع في أسبوع الامتحانات.
**Tone:** default (punchy, playful, clean). **Format:** 1920x1080, 30fps, 20s.

## Visual identity (from the project's own CSS)
- Navy `#1b223c`, gold `#bfa15c`, text `#fefffe`, danger `#be434a`
- Font: Readex Pro (the project's own TTF), RTL
- Real markup and classes mirrored from Table, Form, StatCard, ControlSheet and Welcome styles
- All names and numbers are placeholders (no database rows)

## Music
120 BPM, A minor, 1 beat = 0.5s, 40 beats total. Kick on every beat, hat on offbeats, bass on beats 1 and 3, pluck arpeggio from beat 6. Soft whoosh and tick effects on the same grid, kept low under the music.

## Storyboard (every cut on a beat)
| # | Time | Beats | Scene |
|---|------|-------|-------|
| 1 | 0.0-3.0s | 0-6 | Hook: a stack of paper lists slides in, one flies off and goes red, then the line "ورقة واحدة تضيع... وتضيع الدرجات". |
| 2 | 3.0-6.0s | 6-12 | Reveal: Welcome hero (logo, "نظام إدارة مدرسة التربية الحديثة الخاصة"), quick-access tiles pop in. |
| 3 | 6.0-10.0s | 12-20 | Seat numbers: assign button clicked, table rows fill one by one with placeholder students and seat numbers. |
| 4 | 10.0-14.0s | 20-28 | Secret numbers: form ranges typed in, submit, snackbar "تم اضافة الرقم السري بنجاح". |
| 5 | 14.0-18.0s | 28-36 | Control sheet: export ("تم تصدير الشيت بنجاح"), then file dropped, preview, saved. |
| 6 | 18.0-20.0s | 36-40 | Outro: logo, "الكونترول بدون ورق ضائع". |

## Delivery
`brag.mp4`, `brag.jpg` (settled frame baked in as frame 0), `share-copy.txt`.
