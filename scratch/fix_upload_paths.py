import glob, os

for folder in ['admin', 'superadmin', 'staff']:
    for filepath in glob.glob(f'{folder}/*.php'):
        with open(filepath, 'r', encoding='utf-8', errors='ignore') as f:
            c = f.read()
        
        orig = c
        # Update upload/permohonan to uploads/permohonan
        c = c.replace("__DIR__ . '/upload/permohonan/'", "__DIR__ . '/../uploads/permohonan/'")
        c = c.replace("__DIR__ . '/uploads/permohonan/'", "__DIR__ . '/../uploads/permohonan/'")
        c = c.replace("'upload/permohonan/'", "'../uploads/permohonan/'")
        c = c.replace('"upload/permohonan/"', '"../uploads/permohonan/"')
        c = c.replace("'uploads/maklumat/'", "'../uploads/maklumat/'")
        c = c.replace('"uploads/maklumat/"', '"../uploads/maklumat/"')
        
        if c != orig:
            with open(filepath, 'w', encoding='utf-8') as f:
                f.write(c)
            print(f"Updated upload paths in {filepath}")

print("Upload path replacements complete.")

