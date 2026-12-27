"""Compare the runtime's QR output against an independent, test-only encoder."""
import json
import subprocess
from pathlib import Path
import qrcode
from qrcode.util import QRData, MODE_8BIT_BYTE

root = Path(__file__).resolve().parent.parent
for line in subprocess.check_output(["php", str(root / "tests/qr-fixture.php")], text=True).splitlines():
    fixture = json.loads(line)
    matrices = []
    for mask in range(8):
        qr = qrcode.QRCode(version=10, error_correction=qrcode.constants.ERROR_CORRECT_L,
                           box_size=1, border=0, mask_pattern=mask)
        qr.add_data(QRData(fixture["payload"].encode("utf-8"), mode=MODE_8BIT_BYTE))
        qr.make(fit=False)
        matrices.append([[int(module) for module in row] for row in qr.get_matrix()])
    assert fixture["mask0"] == matrices[0], "Fixed mask QR differs from independent encoder"
    assert fixture["matrix"] in matrices, "Generated QR differs from every valid reference mask"
print("Locally generated QR matrices match an independent standards-based encoder.")
