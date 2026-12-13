"""Inspect synthetic PDF/XLSX exports; requires PyMuPDF and openpyxl locally."""
import os
from pathlib import Path
import subprocess
import tempfile

import fitz
import openpyxl

root = Path(__file__).resolve().parent.parent
php = os.environ.get('APPU_QA_PHP', r'C:\xampp\php\php.exe')
with tempfile.TemporaryDirectory(prefix='appu-export-qa-') as directory:
    subprocess.run([php, str(root / 'tests' / 'reporting-export-fixture.php'), directory], check=True)
    pdf = fitz.open(Path(directory) / 'report.pdf')
    text = ' '.join(' '.join(page.get_text().split()) for page in pdf)
    assert 'de la fila 90' in text
    assert 'Descripci\u00f3n extensa con acentos' in text
    assert all('Generado: 2026-12-05' in page.get_text() for page in pdf)
    assert all('Columna 1' in page.get_text() for page in pdf)
    assert all('FILA-' + str(i) in text for i in range(1, 91))
    for page in pdf:
        for block in page.get_text('blocks'):
            assert 0 <= block[0] <= block[2] <= page.rect.width
            assert 0 <= block[1] <= block[3] <= page.rect.height
    workbook = openpyxl.load_workbook(Path(directory) / 'report.xlsx', data_only=False)
    cells = [cell for sheet in workbook for row in sheet for cell in row if cell.value is not None]
    assert sum(cell.value == '=FORMULA-INOFENSIVA' and cell.data_type == 's' for cell in cells) == 90
    assert any(cell.value == 'Final \u00edntegro de la fila 90' for cell in cells)
    print(f'PASS PDF {len(pdf)} pages, headers and rows; XLSX opens with literal formula-like strings')
    workbook.close()
    pdf.close()
