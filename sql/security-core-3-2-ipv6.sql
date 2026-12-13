-- MariaDB / MySQL. Preserve the full text, including mixed IPv6/IPv4 notation.
ALTER TABLE sessions MODIFY COLUMN sessionIP VARCHAR(45) NOT NULL;
