# junyoung seo — Portfolio

Are.na를 CMS로 사용하는 그래픽 디자인 포트폴리오입니다.
기존 의자와 소리채집 저장소와 별개로 운영합니다.

## 처음 공개하기

Windows에서는 `publish.cmd`를 더블클릭한 뒤 브라우저에서 `seohjunyoung` 계정으로 로그인합니다.
새 공개 저장소 생성, 업로드, Pages 설정과 첫 배포 실행까지 처리합니다.
아래 과정은 수동으로 설정할 때의 방법입니다.

1. GitHub 계정 `seohjunyoung`에 공개 저장소 `seohjunyoung.github.io`를 만듭니다.
2. 이 폴더의 파일을 올립니다. `.github/workflows/pages.yml`도 포함해야 합니다.
3. 저장소 **Settings → Pages → Source → GitHub Actions**를 선택합니다.
4. **Actions → Update portfolio → Run workflow**를 누릅니다.
5. 성공 후 https://seohjunyoung.github.io/ 에서 확인합니다.

## Are.na 수정 반영하기

Are.na에서 수정한 다음 **Actions → Update portfolio → Run workflow**를 누릅니다.
완료되면 제목, 설명, 이미지, 날짜순 목록이 함께 갱신됩니다.
방문자는 Are.na API 요청을 기다리지 않고 생성된 페이지를 바로 받습니다.
Are.na 응답 오류가 있으면 배포를 중단하므로 기존 공개 사이트가 유지됩니다.
이미지는 계속 Are.na 서버에서 불러옵니다.

## 파일 구조

- `source/`: 현재 디자인을 유지한 PHP 템플릿과 CSS
- `scripts/build.php`: Are.na 전체 페이지 수집, HTML 생성
- `scripts/validate.php`: 상세 페이지 수와 내부 링크 검증
- `.github/workflows/pages.yml`: 수동 갱신 및 코드 수정 시 빌드와 배포
- `_site/`: 생성된 공개 파일. Git에는 포함하지 않으며 Actions에서 생성합니다.

공개 산출물에는 HTML과 CSS만 포함됩니다. 테스트 PHP, 캐시, 원본 작업 파일은 배포하지 않습니다.
별도 서버, 유료 도메인, 프레임워크는 필요하지 않습니다.

## 로컬 확인

PHP 8.1 이상과 curl 확장이 필요합니다.

```sh
php scripts/build.php
php -S localhost:8080 -t _site
```

이 폴더는 `my-portfolio` 원본과 분리된 배포용 복사본입니다.
이후 디자인 수정은 이 저장소의 `source/`에 반영해야 공개 사이트에도 적용됩니다.
