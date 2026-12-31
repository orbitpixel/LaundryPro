"""Build a clean LaundryPro hosting package or upload it to a dedicated FTPS account."""
import argparse
import ftplib
import io
import os
from pathlib import Path, PurePosixPath
import ssl
import zipfile

ROOT = Path(__file__).resolve().parents[1]
# Never package local credentials, Git metadata, test data, migrations or logs.
ROOT_FILES = (".htaccess", "config.example.php", "index.php")
DIRS = ("app", "bin", "public")
MARKER = ".laundrypro-deploy-target"


def application_files():
    for name in ROOT_FILES:
        yield ROOT / name
    for dirname in DIRS:
        for path in sorted((ROOT / dirname).rglob("*")):
            if path.is_symlink():
                raise RuntimeError("Symlinks are not permitted in deployment package")
            if path.is_file():
                # The only hidden application file expected is public/.htaccess.
                if any(part.startswith(".") for part in path.relative_to(ROOT).parts) and path.relative_to(ROOT).as_posix() != "public/.htaccess":
                    raise RuntimeError("Unexpected hidden application file")
                if path.name.lower() in ("config.local.php", ".env") or path.suffix.lower() in (".log", ".sql", ".zip", ".bak", ".env"):
                    raise RuntimeError("Non-application file in web package")
                yield path


def package(destination):
    destination.parent.mkdir(parents=True, exist_ok=True)
    with zipfile.ZipFile(destination, "w", zipfile.ZIP_DEFLATED) as archive:
        for path in application_files():
            archive.write(path, path.relative_to(ROOT).as_posix())
    with zipfile.ZipFile(destination) as archive:
        assert archive.testzip() is None
        names = set(archive.namelist())
        assert {"index.php", ".htaccess", "public/index.php", "public/.htaccess", "config.example.php", "app/bootstrap.php"} <= names
        assert "config.local.php" not in names
        print(f"Validated {len(names)} application files in {destination.name}")


def required(name):
    value = os.environ.get(name, "")
    if not value or "\r" in value or "\n" in value:
        raise RuntimeError(f"Missing or invalid setting: {name}")
    return value


def ensure_directory(ftp, root, parents):
    ftp.cwd(root)
    for part in parents:
        try:
            ftp.cwd(part)
        except ftplib.error_perm:
            ftp.mkd(part)
            ftp.cwd(part)


def upload():
    host = required("LP_FTPS_HOST")
    username = required("LP_FTPS_USER")
    password = required("LP_FTPS_PASSWORD")
    directory = required("LP_FTPS_DIRECTORY")
    marker = required("LP_DEPLOY_TARGET_TOKEN")
    if len(marker) < 24:
        raise RuntimeError("Deployment target token must be at least 24 characters")
    if not directory.startswith("/") or ".." in PurePosixPath(directory).parts:
        raise RuntimeError("FTPS directory must be an absolute dedicated app directory")
    if any(char in host for char in ("/", ":", " ")):
        raise RuntimeError("FTPS host must be a hostname, without URL or port")
    context = ssl.create_default_context()
    # Explicit FTPS, verified TLS certificate, encrypted file transfers.
    with ftplib.FTP_TLS(context=context, timeout=30) as ftp:
        ftp.connect(host, 21)
        ftp.login(username, password)
        ftp.prot_p()
        ftp.cwd(directory)
        root = ftp.pwd()
        received = io.BytesIO()
        ftp.retrbinary("RETR " + MARKER, received.write)
        from hmac import compare_digest
        if not compare_digest(received.getvalue().strip(), marker.encode()):
            raise RuntimeError("Wrong deployment target: marker mismatch; no files uploaded")
        # Check the host's private local config exists without reading credentials.
        ftp.voidcmd("TYPE I")
        if not ftp.size("config.local.php"):
            raise RuntimeError("Create config.local.php in the dedicated app directory first")
        # Stage temporary files outside public/; never leave PHP source as a
        # downloadable temporary file under the web document root.
        ensure_directory(ftp, root, (".laundrypro-upload",))
        staging = ftp.pwd()
        try:
            for i, path in enumerate(application_files()):
                relative = path.relative_to(ROOT)
                ensure_directory(ftp, root, relative.parts[:-1])
                destination = ftp.pwd().rstrip("/") + "/" + relative.name
                temp = staging.rstrip("/") + f"/upload-{i}"
                with path.open("rb") as source:
                    ftp.storbinary("STOR " + temp, source)
                # Never delete old files, other websites, database data or local configuration.
                ftp.rename(temp, destination)
        finally:
            # An interrupted upload may leave a private staging file; it is not served.
            ftp.cwd(root)
        print("Application files uploaded; database and origin checks remain required")


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("mode", choices=("package", "upload"))
    parser.add_argument("--output", type=Path, default=ROOT / "dist" / "LaundryPro-hosting.zip")
    args = parser.parse_args()
    if args.mode == "package":
        package(args.output)
    else:
        upload()
