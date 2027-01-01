<?php

declare(strict_types=1);

namespace Arara\Resources;

use GuzzleHttp\Psr7\MultipartStream;

final class Media extends BaseResource
{
    /**
     * POST /v1/media/upload. Devolve `url` e `directUrl`; use em `messages->send(mediaUrl: ...)`.
     *
     * Limites da API: imagem 5 MB; áudio e vídeo 16 MB; PDF, Office, txt e csv 100 MB.
     *
     * @param string|resource $contents conteúdo do arquivo ou um stream aberto (fopen)
     * @return array<string, mixed>
     */
    public function upload(mixed $contents, string $filename, string $contentType): array
    {
        $body = new MultipartStream([[
            'name' => 'file',
            'contents' => $contents,
            'filename' => $filename,
            'headers' => ['Content-Type' => $contentType],
        ]]);

        return $this->httpPost('media/upload', [
            // Sobrepõe o Content-Type JSON padrão do client.
            'headers' => ['Content-Type' => 'multipart/form-data; boundary=' . $body->getBoundary()],
            'body' => $body,
        ]);
    }
}
