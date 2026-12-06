import http from "node:http";
import { createHash } from "node:crypto";
const files = new Map();
http.createServer(async (req, res) => {
    const url = new URL(req.url, "http://127.0.0.1:8094");
    res.setHeader("Access-Control-Allow-Origin", req.headers.origin || "*");
    res.setHeader("Access-Control-Allow-Methods", "GET, HEAD, PUT, OPTIONS");
    res.setHeader("Access-Control-Allow-Headers", "*");
    res.setHeader(
        "Access-Control-Expose-Headers",
        "Content-Length, Content-Range, Accept-Ranges, ETag",
    );
    if (req.method === "OPTIONS") {
        res.writeHead(204);
        res.end();
        return;
    }
    if (url.pathname === "/health") {
        res.end("ok");
        return;
    }
    if (req.method === "PUT") {
        const chunks = [];
        for await (const chunk of req) chunks.push(chunk);
        const data = Buffer.concat(chunks);
        files.set(url.pathname, {
            data,
            type: req.headers["content-type"] || "application/octet-stream",
        });
        res.setHeader(
            "ETag",
            `"${createHash("md5").update(data).digest("hex")}"`,
        );
        res.end();
        return;
    }
    if (req.method === "DELETE") {
        files.delete(url.pathname);
        res.writeHead(204);
        res.end();
        return;
    }
    const file = files.get(url.pathname);
    if (!file) {
        res.writeHead(404);
        res.end();
        return;
    }
    res.setHeader("Content-Type", file.type);
    res.setHeader("Accept-Ranges", "bytes");
    res.setHeader("ETag", '"fixture"');
    res.setHeader("Last-Modified", new Date().toUTCString());
    let start = 0,
        end = file.data.length - 1;
    if (req.headers.range) {
        const match = /bytes=(\d+)-(\d*)/.exec(req.headers.range);
        if (match) {
            start = Number(match[1]);
            end = match[2] ? Math.min(end, Number(match[2])) : end;
            res.statusCode = 206;
            res.setHeader(
                "Content-Range",
                `bytes ${start}-${end}/${file.data.length}`,
            );
        }
    }
    res.setHeader("Content-Length", end - start + 1);
    res.end(
        req.method === "HEAD" ? undefined : file.data.subarray(start, end + 1),
    );
}).listen(8094, "127.0.0.1");
