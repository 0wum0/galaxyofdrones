# The turning planet of the watch face, a seamless film: python3 tools/planet.py <folder> <planet 1-7> [pictures]
import numpy as np,os,sys
from PIL import Image
R0=os.path.join(os.path.dirname(os.path.abspath(__file__)),'../../wear/src/main/res/drawable-nodpi/')
OUT=sys.argv[1]+"/";W,H=430,236
SC=.84;N=120
GLOW=np.array([[159,211,107],[111,182,255],[255,194,122],[196,204,216],[255,106,60],[79,224,240],[208,140,255]])/255.
def surface(i):
    t=np.asarray(Image.open(f'{R0}globe_{i}.webp').convert('RGB')).astype(np.float32)/255
    h,w,_=t.shape;half=w//2;b=90  # half a turn, blended at the seam
    a=t[:,:half].copy();k=np.linspace(0,1,b)[None,:,None];k=k*k*(3-2*k)
    a[:,-b:]=a[:,-b:]*(1-k)+t[:,-b:]*k      # it goes on in the first column
    return a
def sample(t,u,v):
    h,w,_=t.shape;x=u*w;y=np.clip(v*(h-1),0,h-1.001)
    x0=np.floor(x).astype(int);y0=y.astype(int);fx=(x-x0)[...,None];fy=(y-y0)[...,None]
    p=lambda yy,xx:t[yy,xx%w]
    return (p(y0,x0)*(1-fx)+p(y0,x0+1)*fx)*(1-fy)+(p(y0+1,x0)*(1-fx)+p(y0+1,x0+1)*fx)*fy
def frames(i,count=N):
    t=surface(i);g=GLOW[i-1];s=2*SC;w,h=round(W*s),round(H*s)
    y,x=np.mgrid[0:h,0:w]/s;R=204.;cx,cy=W/2,22+R
    px,py=(x+.25-cx)/R,(y+.25-cy)/R;d=px*px+py*py;r=np.sqrt(d);z=np.sqrt(np.clip(1-d,0,1))
    nx,ny=px*.97-py*.24,px*.24+py*.97
    lon=np.arctan2(nx,z)/np.pi;lat=np.arccos(np.clip(-ny,-1,1))/np.pi
    L=np.array([-.30,-.95,.10]);L/=np.linalg.norm(L)
    lam=px*L[0]+py*L[1]+z*L[2]
    day=np.clip(lam*1.45+.03,0,1)**1.05;rim=(1-z)**3
    hx,hy,hz=L[0],L[1],L[2]+1;n=np.sqrt(hx*hx+hy*hy+hz*hz);spec=np.clip((px*hx+py*hy+z*hz)/n,0,1)**38
    edge=np.clip((1-r)*R*s/1.0+.5,0,1)[...,None]
    sun=np.clip(-(px*.30+py*.95)/np.maximum(r,1e-6),0,1)
    halo=np.exp(-np.clip(r-1,0,None)*R/5.5)*.95*sun**1.5+np.exp(-np.clip(r-1,0,None)*R/15)*.33*sun
    halo=np.clip(halo,0,1)*np.clip((y)/8,0,1)
    for f in range(count):
        c=sample(t,(lon+f/N)%1,lat)
        light=c*(.035+1.28*day)[...,None]
        if i in(5,6,7): light+=np.clip(c-.45,0,1)*(.42*(1-day))[...,None]      # it glows at night too
        elif i==2 or i==1: light+=spec[...,None]*np.clip(c[...,2:3]-c[...,:1],0,1)*1.1
        light+=g*(rim*(.12+1.5*day))[...,None]
        rgb=np.clip(light,0,1);a=edge[...,0]+(1-edge[...,0])*halo
        col=(rgb*edge+g*.9*(1-edge)*halo[...,None]+(1-edge)*halo[...,None]*.1)/np.maximum(a,1e-4)[...,None]
        im=np.dstack([np.clip(col,0,1),a]);im=im.reshape(h//2,2,w//2,2,4).mean((1,3)) if h%2==0 and w%2==0 else im[:h//2*2,:w//2*2].reshape(h//2,2,w//2,2,4).mean((1,3))
        yield Image.fromarray((im*255+.5).astype(np.uint8),'RGBA')
if __name__=='__main__':
    i=int(sys.argv[2]);n=int(sys.argv[3]) if len(sys.argv)>3 else N
    fs=list(frames(i,n));fs[0].save(OUT+f'horizon_{i}.png')
    if n==N: fs[0].save(OUT+f'horizon_{i}.webp',save_all=True,append_images=fs[1:],duration=83,loop=0,quality=62,alpha_quality=80,method=4,minimize_size=False)
