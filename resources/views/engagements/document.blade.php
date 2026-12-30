<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Bon d'Engagement {{ $engagement->numero }}</title>
    <style>
        @page { margin: 1cm; size: portrait; }
        body {
            font-family: Arial, sans-serif;
            font-size: 10pt;
            background: #fce4ec;
            margin: 0;
            padding: 20px;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
            background: #fce4ec;
            padding: 20px;
            border: 2px solid #333;
        }
        .header {
            display: flex;
            justify-content: space-between;
            border-bottom: 2px solid #333;
            padding-bottom: 10px;
            margin-bottom: 15px;
        }
        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-bottom: 15px;
        }
        .box {
            border: 1px solid #333;
            padding: 10px;
        }
        .box h4 {
            margin: -10px -10px 8px -10px;
            font-size: 10pt;
            border-bottom: 1px solid #333;
            background: #f8bbd9;
            padding: 5px 10px;
        }
        .box p {
            margin: 5px 0;
            font-size: 9.5pt;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.5pt;
        }
        th, td {
            border: 1px solid #333;
            padding: 6px 8px;
        }
        th {
            background: #f8bbd9;
        }
        .signature-section {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-top: 25px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .signature-box {
            border: 1px solid #333;
            padding: 10px;
            text-align: center;
            font-size: 8.5pt;
        }
        .signature-box h4 {
            margin: -10px -10px 10px -10px;
            font-size: 8.5pt;
            border-bottom: 1px solid #333;
            background: #f8bbd9;
            padding: 6px 8px;
            min-height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .signature-space {
            height: 110px;
        }
        @media print {
            body { background: #fce4ec; padding: 0; }
            .container { border: 2px solid #333; }
        }
    </style>
</head>
<body>
    @php
        $compte = $engagement->compte ?? $engagement->commande?->compte;
        $service = $engagement->service ?? $engagement->commande?->service;
    @endphp
    <div class="container">
        <div class="header">
            <div style="text-align: center;">
                <strong>REPUBLIQUE DU SENEGAL</strong><br>
                <span style="font-size: 8pt;">Un peuple - Un but - Une foi</span><br>
                <img src="{{ asset('entete/drapeau.png') }}" alt="Logo" style="width: 50px; height: auto;"><br>
                <span style="font-size: 8pt;">HOPITAL ARISTIDE LE DANTEC</span><br>
                <img src="{{ asset('entete/hald.jpg') }}" alt="Logo" style="width: 200px; height: auto;">
            </div>
            <div style="text-align: center;">
                <h2 style="margin: 0;">BON D'ENGAGEMENT</h2>
                <p style="margin: 5px 0;">N° {{ $engagement->numero }}</p>
            </div>
            <div style="text-align: right;">
                <p>GESTION: {{ $engagement->budget?->annee ?? date('Y') }}</p>
                <p>Dakar, le {{ $engagement->date ? \Carbon\Carbon::parse($engagement->date)->format('d/m/Y') : date('d/m/Y') }}</p>
            </div>
        </div>

        <div class="grid-2">
            <div class="box">
                <h4>DÉPENSE</h4>
                <p><strong>Nature:</strong> {{ $engagement->nature ?? 'Fonctionnement' }}</p>
                <p><strong>Objet:</strong> {{ $compte->libelle ?? '-' }}</p></p>
                <p style="margin-top: 10px;"><strong>Montant:</strong> <span style="font-weight: bold; font-size: 10.5pt;">{{ number_format($engagement->montant, 0, ',', ' ') }} FCFA</span></p>
            </div>
            <div class="box">
                <h4>IMPUTATION BUDGÉTAIRE</h4>
              <!--   <p><strong>Budget:</strong> {{ $engagement->nature ?? 'Fonctionnement' }}</p>
                <p><strong>Compte principal:</strong> {{ $compte ? substr($compte->numero, 0, 2) : '-' }}</p>
                <p><strong>Compte d'imputation:</strong> {{ $compte->numero ?? '-' }}</p>
                <p><strong>Libellé:</strong> {{ $compte->libelle ?? '-' }}</p> -->
                <p>N° compte: <strong>{{ $compte->numero ?? '-' }}</strong></p>
                <p>Intitulé du compte: <strong>{{ $compte->libelle ?? '-' }}</strong></p>
                <p>Dotation: <strong>{{ number_format($dotation ?? ((float) $engagement->credits_ouverts + (float) $engagement->modifications_credits), 0, ',', ' ') }} FCFA</strong></p>
                <p>Disponible: <strong>{{ number_format($engagement->nouveau_disponible, 0, ',', ' ') }} FCFA</strong></p>
            </div>
        </div>

        <div class="box" style="margin-bottom: 15px;">
            <h4>DÉSIGNATION DU FOURNISSEUR / BÉNÉFICIAIRE</h4>
            <p style="font-size: 11pt; font-weight: bold;">{{ $engagement->nom_fournisseur ?? 'Non spécifié' }}</p>
            <p><strong>Service bénéficiaire:</strong> {{ $service->nom ?? '-' }}</p>
        </div>

        <div class="box">
            <h4>SITUATION DES ENGAGEMENTS</h4>
            <table>
                <tr>
                    <td>Crédits ouverts</td>
                    <td style="text-align: right; width: 35%;">{{ number_format($engagement->credits_ouverts, 0, ',', ' ') }} FCFA</td>
                </tr>
                <tr>
                    <td>Modifications de crédits</td>
                    <td style="text-align: right;">{{ number_format($engagement->modifications_credits, 0, ',', ' ') }} FCFA</td>
                </tr>
                <tr>
                    <td>Engagements antérieurs</td>
                    <td style="text-align: right;">{{ number_format($engagement->engagements_anterieurs, 0, ',', ' ') }} FCFA</td>
                </tr>
                <tr>
                    <td>Disponible avant</td>
                    <td style="text-align: right;">{{ number_format($engagement->disponible_avant, 0, ',', ' ') }} FCFA</td>
                </tr>
                <tr>
                    <td>Dépenses du jour</td>
                    <td style="text-align: right;">{{ number_format($engagement->montant, 0, ',', ' ') }} FCFA</td>
                </tr>
                <tr style="font-weight: bold; background: #f8bbd9;">
                    <td>Nouveau disponible</td>
                    <td style="text-align: right;">{{ number_format($engagement->nouveau_disponible, 0, ',', ' ') }} FCFA</td>
                </tr>
            </table>
        </div>

        <div class="signature-section">
            <div class="signature-box">
                <h4>Chef du Service Administratif et Financier</h4>
                <div class="signature-space"></div>
            </div>
            <div class="signature-box">
                <h4>Le Contrôleur de gestion</h4>
                <div class="signature-space"></div>
            </div>
            <div class="signature-box">
                <h4>Le Directeur</h4>
                <div class="signature-space"></div>
            </div>
        </div>
    </div>
    <script>
        window.onload = function() { window.print(); }
    </script>
</body>
</html>
