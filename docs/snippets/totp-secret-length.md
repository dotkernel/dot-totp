Pass 32 to `generateSecretBase32()`. Each Base32 character holds 5 bits, so 32 characters give the 160 bits that RFC 4226 recommends.
The default of 16 characters gives only 80 bits, which is less than the minimum of 128 bits in that RFC. Existing secrets continue to work.
