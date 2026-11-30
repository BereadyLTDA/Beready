<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: Arial, sans-serif; background: #f4f4f4; padding: 20px; }
        .container { max-width: 600px; margin: 0 auto; background: white; border-radius: 12px; padding: 30px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .header { text-align: center; margin-bottom: 30px; }
        .logo { font-size: 28px; font-weight: bold; color: #667eea; }
        table { width: 100%; border-collapse: collapse; margin: 16px 0; }
        td { padding: 10px 8px; border-bottom: 1px solid #eee; }
        td.valor { text-align: right; font-weight: bold; color: #333; }
        .button { display: inline-block; background: linear-gradient(135deg, #667eea, #764ba2); color: white !important; padding: 12px 24px; text-decoration: none; border-radius: 8px; margin: 20px 0; }
        .footer { margin-top: 30px; font-size: 12px; color: #999; text-align: center; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="logo">BeReady</div>
        </div>
        <h2>Olá, {{ $nome }}! Este foi o seu mês ({{ $mes }}).</h2>
        <table>
            <tr><td>Tempo de estudo</td><td class="valor">{{ $minutos }} min</td></tr>
            <tr><td>Cards revisados</td><td class="valor">{{ $cards_revisados }}</td></tr>
            @if ($acerto !== null)
                <tr><td>Acertos</td><td class="valor">{{ $acerto }}%</td></tr>
            @endif
            <tr><td>Lições da trilha concluídas</td><td class="valor">{{ $licoes_concluidas }}</td></tr>
            <tr><td>Textos corrigidos</td><td class="valor">{{ $escritas }}</td></tr>
            @if ($pronuncia_media !== null)
                <tr><td>Nota média de pronúncia</td><td class="valor">{{ $pronuncia_media }}%</td></tr>
            @endif
            @if ($nivel)
                <tr><td>Seu nível de inglês</td><td class="valor">{{ $nivel }}</td></tr>
            @endif
        </table>
        @if (count($certificados))
            <p>Parabéns! Você ganhou {{ count($certificados) === 1 ? 'um certificado' : count($certificados).' certificados' }} neste mês:</p>
            <ul>
                @foreach ($certificados as $codigo)
                    <li><a href="{{ $certificadoBase.$codigo }}">{{ $codigo }}</a></li>
                @endforeach
            </ul>
        @endif
        <div style="text-align: center;">
            <a href="{{ $link }}" class="button">Ver a minha evolução</a>
        </div>
        <p>Não quer mais estes e-mails? Desligue as notificações nas <a href="{{ $preferencias }}">preferências</a>.</p>
        <div class="footer">
            BeReady - Aprendizado de Inglês<br>
            Este e-mail foi enviado automaticamente, não responda.
        </div>
    </div>
</body>
</html>
