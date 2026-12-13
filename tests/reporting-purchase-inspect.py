"""Read the synthetic R17 HTTP response on stdin when APPU_QA_INSPECT_R17=1."""
from io import BytesIO
import re
import sys

data = sys.stdin.buffer.read()
order = [10, 11, *range(9, 0, -1), 12]
expected = [100, 100, *range(90, 0, -10), None]
if sys.argv[1] == "xlsx":
    import openpyxl

    book = openpyxl.load_workbook(BytesIO(data), read_only=True)
    rows = list(book.active.values)
    header = next(i for i, row in enumerate(rows) if row[0] == "Código de proveedor")
    records = rows[header + 1:]
    assert [r[1] for r in records] == [f"Proveedor QA {n}" for n in order]
    assert [r[2] or None for r in records] == [*range(1, 12), None]
    assert [r[8] if r[8] != "" else None for r in records] == expected
    assert records[-1][5:8] == (1, 0, 1)
    book.close()
elif sys.argv[1] == "pdf":
    import pymupdf

    with pymupdf.open(stream=data, filetype="pdf") as document:
        pages = [" ".join(page.get_text().split()) for page in document]
        assert len(pages) == 3
        for page, text in zip(document, pages):
            assert "Código de proveedor" in text
            assert [int(v) for v in re.findall(r"QA-PC-[a-fA-F0-9]+-P(\d+)", text)] == order
            for block in page.get_text("blocks"):
                assert 0 <= block[0] <= block[2] <= page.rect.width
                assert 0 <= block[1] <= block[3] <= page.rect.height
        assert "Base conciliada sin IGV" in pages[1]
        assert "1 0 1 N/D" in pages[1]
        assert "650 PEN" in pages[0]
else:
    raise ValueError("Formato de prueba inválido")
print("PASS R17", sys.argv[1], "12 providers and incomplete coverage")
