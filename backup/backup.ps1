Set-Location $PSScriptRoot
docker exec dbserver sh -c 'mariadb-dump -uroot -p$MYSQL_ROOT_PASSWORD --single-transaction kopikita | gzip > /tmp/appdb.sql.gz'
docker cp dbserver:/tmp/appdb.sql.gz .\appdb.sql.gz
$tgl = Get-Date -Format "yyyyMMdd-HHmmss"
docker run --rm --network kelompok9 -v "${PWD}:/aws" --env-file .env amazon/aws-cli --endpoint-url http://garage:3900 s3 cp appdb.sql.gz s3://backup-sjk/harian/appdb-$tgl.sql.gz
docker exec dbserver rm /tmp/appdb.sql.gz
Remove-Item .\appdb.sql.gz
docker run --rm --network kelompok9 --env-file .env amazon/aws-cli --endpoint-url http://garage:3900 s3 ls s3://backup-sjk/harian/
