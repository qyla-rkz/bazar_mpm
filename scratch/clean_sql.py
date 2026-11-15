import re

with open('bazar_mpm.sql', 'r', encoding='utf-8') as f:
    sql = f.read()

# Remove all COLLATE ... statements
sql = re.sub(r'\s+COLLATE=[a-zA-Z0-9_]+', '', sql)
sql = re.sub(r'\s+COLLATE\s+[a-zA-Z0-9_]+', '', sql)
sql = re.sub(r'CHARACTER SET [a-zA-Z0-9_]+\s*', '', sql)

# Add DROP TABLE IF EXISTS at the top after START TRANSACTION
drop_block = """
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `password_otp`;
DROP TABLE IF EXISTS `permohonan_bazar`;
DROP TABLE IF EXISTS `petak_tahunan`;
DROP TABLE IF EXISTS `pengguna`;
DROP TABLE IF EXISTS `lokasi_bazar`;
DROP TABLE IF EXISTS `maklumat`;
DROP TABLE IF EXISTS `jabatan`;
SET FOREIGN_KEY_CHECKS = 1;
"""

if 'SET FOREIGN_KEY_CHECKS = 0;' not in sql:
    sql = sql.replace('SET time_zone = "+00:00";', 'SET time_zone = "+00:00";\n' + drop_block)

with open('bazar_mpm.sql', 'w', encoding='utf-8') as f:
    f.write(sql)

print('SQL cleaned successfully.')

