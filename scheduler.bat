@echo off
cd /d "C:\Users\Usuario\Desktop\Ren\AENA SCRAPING\taxixi-flights-manager"
"C:\php\php.exe" artisan schedule:run >> "storage\logs\schedule.log" 2>&1
