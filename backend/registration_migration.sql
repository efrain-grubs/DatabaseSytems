-- MemberId keeps its type and values. MySQL requires this for the metadata change.
SET SESSION foreign_key_checks = 0;

ALTER TABLE MEMBER
    MODIFY MemberId INT NOT NULL AUTO_INCREMENT,
    MODIFY Password VARCHAR(255),
    ADD UNIQUE INDEX member_email_unique (Email);

SET SESSION foreign_key_checks = 1;
