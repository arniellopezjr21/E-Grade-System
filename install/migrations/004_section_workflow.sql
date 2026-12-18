-- 004: sino ang gumawa ng section (para sa teacher na gumawa ng section bilang subject teacher habang wala pang adviser)
ALTER TABLE sections ADD COLUMN created_by INT UNSIGNED NULL;
