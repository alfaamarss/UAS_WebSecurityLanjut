<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CampusConnect API — Swagger UI</title>
    <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5.18.2/swagger-ui.css">
    <style>
        body { margin: 0; background: #f8fafc; font-family: system-ui, -apple-system, sans-serif; }
        .cc-banner {
            background: #1b365d;
            color: #ffffff;
            padding: 12px 24px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            font-size: 13px;
        }
        .cc-banner strong { font-size: 15px; }
        .cc-accounts { opacity: 0.92; }
        .cc-accounts code {
            background: rgba(255,255,255,0.16);
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 12px;
        }
    </style>
</head>
<body>
    <div class="cc-banner">
        <div>
            <strong>CampusConnect Secure REST API</strong> — Interactive Swagger UI (Web Security Lanjut P15)
        </div>
        <div class="cc-accounts">
            Akun Dummy (Password: <code>CampusConnect#2026</code>):
            <code>mahasiswa.a@campusconnect.ac.id</code> |
            <code>dosen.a@campusconnect.ac.id</code> |
            <code>admin@campusconnect.ac.id</code>
        </div>
    </div>
    <div id="swagger-ui"></div>

    <script src="https://unpkg.com/swagger-ui-dist@5.18.2/swagger-ui-bundle.js"></script>
    <script>
        window.onload = function () {
            window.ui = SwaggerUIBundle({
                url: "{{ route('swagger.spec') }}",
                dom_id: '#swagger-ui',
                deepLinking: true,
                persistAuthorization: true,
                displayRequestDuration: true,
                presets: [
                    SwaggerUIBundle.presets.apis,
                    SwaggerUIBundle.SwaggerUIStandalonePreset
                ],
                layout: "BaseLayout"
            });
        };
    </script>
</body>
</html>
