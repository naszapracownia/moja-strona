# Allegro Integration module

## Wymagania wstępne
- PrestaShop 1.7.x
- Konto Allegro (środowisko produkcyjne lub sandbox)
- Zarejestrowana aplikacja Allegro z poprawnie skonfigurowanym redirect URI

## Instalacja modułu
1. Skopiuj katalog `modules/allegrointegration` do katalogu `modules/` swojej instancji PrestaShop.
2. W panelu administratora wejdź w **Moduły > Menedżer modułów** i wyszukaj *Allegro Integration*.
3. Kliknij **Zainstaluj** i potwierdź wymagane uprawnienia.
4. Po instalacji uzupełnij ustawienia modułu:
   - `Client ID` i `Client secret` pobrane z panelu Allegro.
   - `Redirect URI` – adres URL wskazujący na `module/allegrointegration/oauthcallback` (np. `https://twojsklep.pl/index.php?fc=module&module=allegrointegration&controller=oauthcallback`).
   - Wybierz środowisko (`Sandbox` lub `Production`).
   - Zdefiniuj harmonogram synchronizacji (domyślnie co 15 minut).

## Autoryzacja OAuth2
1. Po zapisaniu konfiguracji kliknij przycisk **Authorize Allegro account** w panelu modułu.
2. Zaloguj się do Allegro i zatwierdź uprawnienia.
3. Po przekierowaniu zobaczysz komunikat o powodzeniu i token zostanie zapisany w module.

## Konfiguracja CRON
1. Upewnij się, że moduł **Cronjobs** w PrestaShop jest zainstalowany.
2. Dodaj nowe zadanie CRON uruchamiające moduł `allegrointegration` (hook `actionCronJob`) zgodnie z ustawionym harmonogramem.

## Mapowanie statusów
- W sekcji *Status mapping* przypisz statusy Allegro do odpowiadających im statusów PrestaShop. Warto skonfigurować co najmniej statusy `READY_FOR_PROCESSING` i `CANCELLED`.

## Synchronizacja zamówień
- Moduł pobiera zamówienia z Allegro, tworzy klientów, adresy, produkty (jeżeli nie istnieją) i finalizuje zamówienia w PrestaShop.
- Przypisanie transakcji jest przechowywane w tabeli `ps_allegro_orders`, dzięki czemu kolejne synchronizacje nie tworzą duplikatów.

## Logi i diagnostyka
- Ostatnie wpisy synchronizacji są widoczne w panelu modułu.
- Dodatkowe dane znajdują się w tabeli `ps_allegro_logs`.

## Testy w środowisku sandbox
1. Przełącz środowisko modułu na `Sandbox`.
2. Użyj poświadczeń z [https://developer.allegro.pl](https://developer.allegro.pl).
3. Przetestuj tworzenie zamówień w sandboxie Allegro i uruchom synchronizację (ręcznie przez CRON lub przyciskiem w module Cronjobs).

## Aktualizacja / odinstalowanie
- Odinstalowanie modułu usunie tabele pomocnicze (`ps_allegro_tokens`, `ps_allegro_logs`, `ps_allegro_status_mapping`, `ps_allegro_orders`).
- Przed odinstalowaniem wykonaj kopię zapasową danych, jeżeli chcesz zachować historię tokenów lub logów.
